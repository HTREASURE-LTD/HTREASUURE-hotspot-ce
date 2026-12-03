<?php

namespace App\Payment;

use Doctrine\DBAL\Connection;

/**
 * Promo codes (Payments > Promo codes): a percentage or a naira amount off a
 * plan bought on the portal, optionally only for one plan, between two dates,
 * and for a number of uses.
 *
 * A use is a paid payment with the code. A payment started in the last
 * 30 minutes and not yet paid also holds a use, so the last use can't be
 * taken by several customers at once.
 */
class PromoCodes
{
    public const PERCENT = 'percent';
    public const AMOUNT = 'amount';
    /** A code never brings a plan under this price */
    public const MIN_PRICE_KOBO = 5000;
    public const PENDING_HOLD_MINUTES = 30;

    public function __construct(private readonly Connection $db)
    {
    }

    /** Codes are matched without case and spaces: "weekend 20" is WEEKEND20 */
    public static function normalise(string $code): string
    {
        return strtoupper((string) preg_replace('/\s+/', '', $code));
    }

    public static function validCode(string $code): bool
    {
        return 1 === preg_match('/^[A-Z0-9_-]{3,32}$/', $code);
    }

    /**
     * Every code with its uses and the discount given so far
     *
     * @return list<array<string, mixed>>
     */
    public function all(): array
    {
        return $this->db->fetchAllAssociative(
            "SELECT c.*, pl.name AS plan_name,
                    (SELECT COUNT(*) FROM payment p WHERE p.promo_code = c.code AND p.status = 'paid') AS uses,
                    (SELECT COALESCE(SUM(p.discount_kobo), 0) FROM payment p WHERE p.promo_code = c.code AND p.status = 'paid') AS discount_total,
                    (SELECT COALESCE(SUM(p.amount_kobo), 0) FROM payment p WHERE p.promo_code = c.code AND p.status = 'paid') AS paid_total
             FROM promo_code c LEFT JOIN payment_plan pl ON pl.id = c.plan_id
             ORDER BY c.active DESC, c.created_at DESC, c.id DESC"
        );
    }

    /** An active code within its dates (uses left are not checked) */
    public function anyUsable(\DateTimeImmutable $now): bool
    {
        $at = $now->format('Y-m-d H:i:s');
        try {
            return false !== $this->db->fetchOne(
                'SELECT 1 FROM promo_code WHERE active = 1 AND (starts_at IS NULL OR starts_at <= ?) AND (ends_at IS NULL OR ends_at > ?) LIMIT 1',
                [$at, $at]
            );
        } catch (\Throwable) {
            return false; // not migrated yet: no field on the portal
        }
    }

    public function get(int $id): ?array
    {
        return $this->db->fetchAssociative('SELECT * FROM promo_code WHERE id = ?', [$id]) ?: null;
    }

    public function byCode(string $code): ?array
    {
        return $this->db->fetchAssociative('SELECT * FROM promo_code WHERE code = ?', [self::normalise($code)]) ?: null;
    }

    public function codeTaken(string $code, ?int $exceptId): bool
    {
        $id = $this->db->fetchOne('SELECT id FROM promo_code WHERE code = ?', [self::normalise($code)]);

        return false !== $id && (int) $id !== $exceptId;
    }

    /**
     * @param array{code: string, kind: string, value: int, plan_id: ?int, starts_at: ?string, ends_at: ?string, max_uses: ?int, active: bool, note: ?string} $data
     */
    public function save(?int $id, array $data): int
    {
        $row = [
            'code'      => self::normalise($data['code']),
            'kind'      => $data['kind'],
            'value'     => $data['value'],
            'plan_id'   => $data['plan_id'],
            'starts_at' => $data['starts_at'],
            'ends_at'   => $data['ends_at'],
            'max_uses'  => $data['max_uses'],
            'active'    => $data['active'] ? 1 : 0,
            'note'      => $data['note'],
        ];
        if (null === $id) {
            $this->db->insert('promo_code', $row + ['created_at' => date('Y-m-d H:i:s')]);

            return (int) $this->db->lastInsertId();
        }
        $this->db->update('promo_code', $row, ['id' => $id]);

        return $id;
    }

    /** Uses so far: paid, plus started and not yet paid in the last 30 minutes */
    public function usesHeld(string $code, \DateTimeImmutable $now): int
    {
        return (int) $this->db->fetchOne(
            "SELECT COUNT(*) FROM payment WHERE promo_code = ? AND (status = 'paid' OR (status = 'pending' AND created_at >= ?))",
            // payment.created_at is in PHP's time zone
            [$code, $now->setTimezone(new \DateTimeZone(date_default_timezone_get()))->modify('-' . self::PENDING_HOLD_MINUTES . ' minutes')->format('Y-m-d H:i:s')]
        );
    }

    /**
     * The price of a plan with a code ($now in the hotspot's time zone, as the
     * dates entered on the admin page)
     *
     * @return array{code: string, discount_kobo: int, amount_kobo: int}|string the discount, or why the code can't be used
     *                                                                         (unknown, not_started, ended, used_up, other_plan)
     */
    public function apply(string $input, array $plan, \DateTimeImmutable $now): array|string
    {
        $code = self::normalise($input);
        $promo = self::validCode($code) ? $this->byCode($code) : null;
        if (null === $promo || !$promo['active']) {
            return 'unknown';
        }
        if (null !== $promo['starts_at'] && new \DateTimeImmutable($promo['starts_at']) > $now) {
            return 'not_started';
        }
        if (null !== $promo['ends_at'] && new \DateTimeImmutable($promo['ends_at']) <= $now) {
            return 'ended';
        }
        if (null !== $promo['plan_id'] && (int) $promo['plan_id'] !== (int) $plan['id']) {
            return 'other_plan';
        }
        if (null !== $promo['max_uses'] && $this->usesHeld($code, $now) >= (int) $promo['max_uses']) {
            return 'used_up';
        }
        $price = (int) $plan['price_kobo'];
        $discount = self::PERCENT === $promo['kind']
            ? intdiv($price * (int) $promo['value'], 100)
            : (int) $promo['value'];
        // Never below the minimum price (nor raise a plan that already costs less)
        $discount = max(0, min($discount, $price - self::MIN_PRICE_KOBO));

        return ['code' => $code, 'discount_kobo' => $discount, 'amount_kobo' => $price - $discount];
    }
}
