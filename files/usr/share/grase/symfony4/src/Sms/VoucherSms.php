<?php

namespace App\Sms;

use App\Util\PortalBranding;
use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;

/**
 * Texts a paid voucher (or a top-up confirmation) to the phone number the
 * customer gave on the portal, by SMS, WhatsApp or both (Settings > SMS).
 * At most one send per payment.
 */
class VoucherSms
{
    public const SENT = 'sent';
    public const FAILED = 'failed';
    private const SENDING = 'sending';

    public function __construct(
        private readonly Connection $db,
        private readonly TermiiSms $termii,
        private readonly PortalBranding $branding,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function isEnabled(): bool
    {
        return $this->termii->isEnabled();
    }

    /**
     * Send the SMS for a paid payment, once. Never throws: a failed SMS does not
     * affect the payment (the voucher is on the customer's screen anyway).
     */
    public function sendForPayment(string $reference): void
    {
        try {
            // Claim the payment, so a webhook and the customer's return don't both send
            $claimed = $this->db->executeStatement(
                "UPDATE payment SET sms_status = ? WHERE reference = ? AND status = 'paid' AND phone IS NOT NULL AND sms_status IS NULL",
                [self::SENDING, $reference]
            );
            if (1 !== $claimed) {
                return;
            }
            $payment = $this->db->fetchAssociative('SELECT * FROM payment WHERE reference = ?', [$reference]);
            $text = false === $payment ? null : $this->text($payment);
            $result = null === $text ? ['ok' => false, 'message' => 'Voucher not found'] : $this->termii->sendAll((string) $payment['phone'], $text);
        } catch (\Throwable $e) {
            $result = ['ok' => false, 'message' => mb_substr($e->getMessage(), 0, 250)];
        }
        if (!$result['ok']) {
            $this->logger->warning('Voucher SMS not sent', ['reference' => $reference, 'error' => $result['message']]);
        }
        try {
            $this->db->update('payment', [
                'sms_status'  => $result['ok'] ? self::SENT : self::FAILED,
                'sms_message' => $result['message'],
            ], ['reference' => $reference]);
        } catch (\Throwable) {
        }
    }

    /**
     * The message: business name, voucher and password (or the top-up), under one SMS
     */
    public function text(array $payment): ?string
    {
        $name = mb_substr(trim($this->branding->forPortal()['name']), 0, 30);
        $plan = mb_substr((string) $payment['plan_name'], 0, 30);
        if (!empty($payment['topup_username'])) {
            return sprintf('%s Wi-Fi: %s added to voucher %s. Ref %s', $name, $plan, $payment['topup_username'], $payment['reference']);
        }
        $password = $this->db->fetchOne(
            "SELECT Value FROM radcheck WHERE UserName = ? AND Attribute = 'Cleartext-Password' LIMIT 1",
            [(string) $payment['username']]
        );
        if (false === $password || '' === (string) $payment['username']) {
            return null;
        }

        return sprintf('%s Wi-Fi voucher (%s). Username: %s Password: %s', $name, $plan, $payment['username'], $password);
    }
}
