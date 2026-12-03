<?php

namespace App\Payment;

use App\Entity\Radius\Group;
use App\Entity\Setting;
use App\Sms\VoucherSms;
use App\Util\SettingsUtils;
use App\Util\VoucherService;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * Paid access: plans sold on the portal and the payments for them. A payment
 * becomes a hotspot account (in the plan's group) only after the provider's API
 * confirms it, for the full amount in NGN; that happens once per payment.
 */
class PaymentService
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_PAID = 'paid';
    public const STATUS_FAILED = 'failed';

    /** @var array<string, PaymentGateway> */
    private array $gateways = [];

    public function __construct(
        private readonly Connection $db,
        private readonly EntityManagerInterface $em,
        private readonly SettingsUtils $settings,
        private readonly VoucherService $vouchers,
        private readonly LoggerInterface $logger,
        private readonly VoucherSms $sms,
        PaystackGateway $paystack,
        FlutterwaveGateway $flutterwave,
    ) {
        foreach ([$paystack, $flutterwave] as $gateway) {
            $this->gateways[$gateway->id()] = $gateway;
        }
    }

    /** @return array<string, PaymentGateway> all providers, configured or not */
    public function gateways(): array
    {
        return $this->gateways;
    }

    public function gateway(string $id): ?PaymentGateway
    {
        return $this->gateways[$id] ?? null;
    }

    /** @return array<string, PaymentGateway> providers customers can pay with */
    public function availableGateways(): array
    {
        return array_filter($this->gateways, static fn (PaymentGateway $g) => $g->isConfigured());
    }

    public function isEnabled(): bool
    {
        return (bool) $this->settings->getSettingValue(Setting::PAYMENTS_ENABLED) && [] !== $this->availableGateways();
    }

    /* ---------------------------------------------------------------- plans */

    public function plans(bool $activeOnly = false): array
    {
        return $this->db->fetchAllAssociative(
            'SELECT p.*, g.name AS group_name, g.MaxOctets AS max_octets, g.MaxSeconds AS max_seconds
             FROM payment_plan p LEFT JOIN `groups` g ON g.id = p.group_id'
            . ($activeOnly ? ' WHERE p.active = 1 AND g.id IS NOT NULL' : '')
            . ' ORDER BY p.sort_order, p.price_kobo, p.id'
        );
    }

    public function plan(int $id): ?array
    {
        return $this->db->fetchAssociative(
            'SELECT p.*, g.name AS group_name FROM payment_plan p LEFT JOIN `groups` g ON g.id = p.group_id WHERE p.id = ?',
            [$id]
        ) ?: null;
    }

    public function savePlan(?int $id, string $name, ?string $description, int $priceKobo, Group $group, bool $active, int $sortOrder): int
    {
        $row = [
            'name'        => $name,
            'description' => $description ?: null,
            'price_kobo'  => $priceKobo,
            'group_id'    => $group->getId(),
            'active'      => $active ? 1 : 0,
            'sort_order'  => $sortOrder,
        ];
        if (null === $id) {
            $this->db->insert('payment_plan', $row + ['created_at' => date('Y-m-d H:i:s')]);

            return (int) $this->db->lastInsertId();
        }
        $this->db->update('payment_plan', $row, ['id' => $id]);

        return $id;
    }

    /* ------------------------------------------------------------- payments */

    /**
     * Record a pending payment for a plan (at the price after a promo code,
     * from PromoCodes::apply()); the reference is random (it is also
     * what lets the customer see their voucher after paying)
     */
    public function createPayment(array $plan, string $provider, string $email, ?string $mac, ?string $clientIp, ?string $topupUsername = null, ?string $phone = null, ?array $promo = null): array
    {
        $payment = [
            'reference'   => 'HT-' . strtoupper(bin2hex(random_bytes(10))),
            'provider'    => $provider,
            'plan_id'     => (int) $plan['id'],
            'plan_name'   => (string) $plan['name'],
            'group_id'    => (int) $plan['group_id'],
            'amount_kobo' => null !== $promo ? $promo['amount_kobo'] : (int) $plan['price_kobo'],
            'currency'    => 'NGN',
            'email'       => $email,
            'mac'         => $mac && preg_match('/^([0-9A-F]{2}-){5}[0-9A-F]{2}$/i', $mac) ? strtoupper($mac) : null,
            'client_ip'   => $clientIp && filter_var($clientIp, FILTER_VALIDATE_IP) ? $clientIp : null,
            'status'      => self::STATUS_PENDING,
            'created_at'  => date('Y-m-d H:i:s'),
            'topup_username' => $topupUsername,
            'phone'       => $phone,
            'promo_code'  => $promo['code'] ?? null,
            'discount_kobo' => $promo['discount_kobo'] ?? 0,
        ];
        $this->db->insert('payment', $payment);

        return $this->payment($payment['reference']);
    }

    public function payment(string $reference): ?array
    {
        if (!preg_match('/^HT-[0-9A-F]{20}$/', $reference)) {
            return null;
        }

        return $this->db->fetchAssociative('SELECT * FROM payment WHERE reference = ?', [$reference]) ?: null;
    }

    public function markFailed(string $reference, string $message): void
    {
        $this->db->update('payment', ['status' => self::STATUS_FAILED, 'message' => mb_substr($message, 0, 255)], [
            'reference' => $reference, 'status' => self::STATUS_PENDING,
        ]);
    }

    /**
     * Ask the provider about a payment and, once it is paid in full, create the
     * customer's hotspot account. Safe to call any number of times, from the
     * browser return and from webhooks at once.
     *
     * @return array the payment as it now stands
     */
    public function complete(string $reference): ?array
    {
        $payment = $this->payment($reference);
        if (null === $payment || self::STATUS_PENDING !== $payment['status']) {
            return $payment;
        }
        $gateway = $this->gateway($payment['provider']);
        if (null === $gateway) {
            return $payment;
        }

        try {
            $result = $gateway->verify($reference);
        } catch (PaymentException $e) {
            $this->logger->warning('Payment verification failed', ['reference' => $reference, 'error' => $e->getMessage()]);

            return $payment; // still pending; the customer can check again
        }

        if (VerifyResult::PENDING === $result->status) {
            return $payment;
        }
        if (VerifyResult::FAILED === $result->status) {
            $this->markFailed($reference, $result->message ?? 'Payment failed');

            return $this->payment($reference);
        }
        if ($result->amountKobo < (int) $payment['amount_kobo'] || 'NGN' !== $result->currency) {
            $this->logger->error('Payment amount or currency mismatch', [
                'reference' => $reference, 'expected' => $payment['amount_kobo'], 'paid' => $result->amountKobo, 'currency' => $result->currency,
            ]);
            $this->markFailed($reference, sprintf('Paid %s %d kobo, expected NGN %d kobo', $result->currency, $result->amountKobo, $payment['amount_kobo']));

            return $this->payment($reference);
        }

        // Paid: create the account exactly once (row lock against a concurrent webhook)
        $this->db->transactional(function (Connection $db) use ($reference, $result): void {
            $locked = $db->fetchAssociative('SELECT * FROM payment WHERE reference = ? FOR UPDATE', [$reference]);
            if (!$locked || self::STATUS_PENDING !== $locked['status']) {
                return;
            }
            $group = $this->em->getRepository(Group::class)->find((int) $locked['group_id']);
            if (null === $group) {
                $db->update('payment', ['status' => self::STATUS_FAILED, 'message' => 'Plan group no longer exists; refund the customer'], ['reference' => $reference]);

                return;
            }
            if (!empty($locked['topup_username'])) {
                $username = $this->applyTopup((string) $locked['topup_username'], $group);
                if (null === $username) {
                    $db->update('payment', ['status' => self::STATUS_FAILED, 'message' => 'Voucher to top up no longer exists; refund the customer'], ['reference' => $reference]);

                    return;
                }
            } else {
                [$username] = $this->vouchers->createAccount($group, sprintf('Paid %s (%s)', $locked['plan_name'], $reference));
            }
            $db->update('payment', [
                'status'       => self::STATUS_PAID,
                'provider_ref' => $result->providerRef,
                'username'     => $username,
                'paid_at'      => date('Y-m-d H:i:s'),
                'message'      => null,
            ], ['reference' => $reference]);
        });
        // The voucher by SMS, if the customer gave a number (once; after the account exists)
        $this->sms->sendForPayment($reference);

        return $this->payment($reference);
    }

    /** A voucher that can be topped up: an existing account with a password */
    public function canTopUp(string $username): bool
    {
        return false !== $this->db->fetchOne(
            "SELECT 1 FROM radcheck WHERE UserName = ? AND Attribute = 'Cleartext-Password'",
            [$username]
        );
    }

    /**
     * Add the plan group's data and time to a voucher's own limits. A limit the
     * voucher does not have (unlimited) stays unlimited. An expiry date in the
     * past is removed, so the voucher can be used again.
     *
     * @return string|null the username, or null when the voucher is gone
     */
    private function applyTopup(string $username, Group $group): ?string
    {
        if (!$this->canTopUp($username)) {
            return null;
        }
        foreach (['Max-Octets' => $group->getMaxOctets(), 'Max-All-Session' => $group->getMaxSeconds()] as $attribute => $add) {
            if ($add > 0) {
                $this->db->executeStatement(
                    'UPDATE radcheck SET Value = CAST(CAST(Value AS UNSIGNED) + ? AS CHAR) WHERE UserName = ? AND Attribute = ?',
                    [(int) $add, $username, $attribute]
                );
            }
        }
        $this->db->executeStatement(
            "DELETE FROM radcheck WHERE UserName = ? AND Attribute = 'Expiration' AND STR_TO_DATE(Value, '%M %d %Y %H:%i:%s') < NOW()",
            [$username]
        );

        return $username;
    }

    /** The voucher password for a paid payment (shown to the customer once paid) */
    public function voucherPassword(array $payment): ?string
    {
        // A top-up customer already has their voucher; never show its password from a payment page
        if (self::STATUS_PAID !== $payment['status'] || !$payment['username'] || !empty($payment['topup_username'])) {
            return null;
        }
        $password = $this->db->fetchOne(
            "SELECT Value FROM radcheck WHERE UserName = ? AND Attribute = 'Cleartext-Password' LIMIT 1",
            [$payment['username']]
        );

        return false === $password ? null : (string) $password;
    }

    public function recentPayments(int $limit = 500): array
    {
        return $this->db->fetchAllAssociative(sprintf('SELECT * FROM payment ORDER BY id DESC LIMIT %d', max(1, $limit)));
    }

    /** Totals of paid payments: today, last 30 days */
    public function revenue(): array
    {
        return array_map('intval', $this->db->fetchAssociative(
            "SELECT COALESCE(SUM(CASE WHEN paid_at >= CURDATE() THEN amount_kobo END), 0) AS today,
                    COALESCE(SUM(CASE WHEN paid_at >= CURDATE() - INTERVAL 29 DAY THEN amount_kobo END), 0) AS month,
                    COUNT(CASE WHEN paid_at >= CURDATE() - INTERVAL 29 DAY THEN 1 END) AS month_count
             FROM payment WHERE status = 'paid'"
        ));
    }
}
