<?php

namespace App\Util;

use App\Entity\Radius\Group;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Agents: staff accounts with the Agent role (a shop or kiosk) that sell
 * vouchers from a prepaid balance.
 *
 * The admin tops the balance up when the agent pays in. When the agent makes
 * vouchers, the balance pays the plan's price less the agent's commission;
 * the agent sells them at the plan's price and keeps the difference. Every
 * change of balance is a row of agent_ledger (the balance is their sum), and
 * a sale keeps the price and commission of that day.
 */
class Agents
{
    public const ROLE = 'ROLE_AGENT';
    public const TOPUP = 'topup';
    public const SALE = 'sale';
    public const DEDUCT = 'deduct';
    /** 50% at most: 5000 basis points */
    public const MAX_COMMISSION_BP = 5000;
    public const MAX_TOPUP_KOBO = 100_000_000; // ₦1,000,000 at a time

    public function __construct(
        private readonly Connection $db,
        private readonly EntityManagerInterface $em,
        private readonly VoucherService $vouchers,
    ) {
    }

    /** Agent accounts, with their settings (commission 0 until set) */
    public function usernames(): array
    {
        return array_map('strval', $this->db->fetchFirstColumn('SELECT username FROM auth WHERE role = ? ORDER BY username', [self::ROLE]));
    }

    public function isAgent(string $username): bool
    {
        return false !== $this->db->fetchOne('SELECT 1 FROM auth WHERE username = ? AND role = ?', [$username, self::ROLE]);
    }

    /** @return array{username: string, commission_bp: int, phone: ?string, note: ?string, balance_kobo: int} */
    public function get(string $username): array
    {
        $row = $this->db->fetchAssociative('SELECT commission_bp, phone, note FROM agent WHERE username = ?', [$username]) ?: [];

        return [
            'username'      => $username,
            'commission_bp' => (int) ($row['commission_bp'] ?? 0),
            'phone'         => $row['phone'] ?? null,
            'note'          => $row['note'] ?? null,
            'balance_kobo'  => $this->balance($username),
        ];
    }

    public function balance(string $username): int
    {
        return (int) $this->db->fetchOne('SELECT COALESCE(SUM(amount_kobo), 0) FROM agent_ledger WHERE username = ?', [$username]);
    }

    public function save(string $username, int $commissionBp, ?string $phone, ?string $note): void
    {
        $this->db->executeStatement(
            'INSERT INTO agent (username, commission_bp, phone, note, created_at) VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE commission_bp = VALUES(commission_bp), phone = VALUES(phone), note = VALUES(note)',
            [$username, $commissionBp, $phone, $note, date('Y-m-d H:i:s')]
        );
    }

    /** Money the agent paid in (positive) */
    public function topUp(string $username, int $amountKobo, ?string $note, ?string $by): int
    {
        if ($amountKobo < 1 || $amountKobo > self::MAX_TOPUP_KOBO) {
            throw new \InvalidArgumentException('Top-up out of range');
        }

        return $this->inLock($username, function () use ($username, $amountKobo, $note, $by): int {
            $this->entry($username, self::TOPUP, $amountKobo, $note, $by);

            return $this->balance($username);
        });
    }

    /**
     * A correction taken off the balance (a top-up entered twice, money
     * refunded to the agent). The balance cannot go below zero.
     *
     * @return int|null the new balance, null when the balance is too small
     */
    public function deduct(string $username, int $amountKobo, string $note, ?string $by): ?int
    {
        if ($amountKobo < 1 || $amountKobo > self::MAX_TOPUP_KOBO) {
            throw new \InvalidArgumentException('Amount out of range');
        }

        return $this->inLock($username, function () use ($username, $amountKobo, $note, $by): ?int {
            if ($this->balance($username) < $amountKobo) {
                return null;
            }
            $this->entry($username, self::DEDUCT, -$amountKobo, $note, $by);

            return $this->balance($username);
        });
    }

    /** What the balance pays for $quantity vouchers of a plan: [retail, commission, cost] */
    public static function price(int $priceKobo, int $quantity, int $commissionBp): array
    {
        $retail = $priceKobo * $quantity;
        $commission = intdiv($retail * $commissionBp, 10000);

        return [$retail, $commission, $retail - $commission];
    }

    /**
     * Vouchers of a plan, paid from the agent's balance
     *
     * @param array{id: int|string, name: string, price_kobo: int|string, group_id: int|string} $plan
     *
     * @return array{batch_id: int, cost_kobo: int, balance_kobo: int}|array{short_kobo: int, cost_kobo: int, balance_kobo: int}
     *                                                                                                                      the batch, or how much is missing
     */
    public function sell(string $username, array $plan, int $quantity, string $batchName, int $usernameLength, int $passwordLength): array
    {
        $group = $this->em->getRepository(Group::class)->find((int) $plan['group_id'])
            ?? throw new \InvalidArgumentException('The plan has no group');

        return $this->inLock($username, function () use ($username, $plan, $quantity, $batchName, $usernameLength, $passwordLength, $group): array {
            [$retail, $commission, $cost] = self::price((int) $plan['price_kobo'], $quantity, $this->get($username)['commission_bp']);
            $balance = $this->balance($username);
            if ($balance < $cost) {
                return ['short_kobo' => $cost - $balance, 'cost_kobo' => $cost, 'balance_kobo' => $balance];
            }
            $batchId = $this->vouchers->createBatch($batchName, $group, $quantity, '', $usernameLength, $passwordLength, $username, (int) $plan['price_kobo']);
            $this->db->insert('agent_ledger', [
                'username'        => $username,
                'kind'            => self::SALE,
                'amount_kobo'     => -$cost,
                'retail_kobo'     => $retail,
                'commission_kobo' => $commission,
                'vouchers'        => $quantity,
                'batch_id'        => $batchId,
                'note'            => mb_substr((string) $plan['name'], 0, 255),
                'created_by'      => $username,
                'created_at'      => date('Y-m-d H:i:s'),
            ]);

            return ['batch_id' => $batchId, 'cost_kobo' => $cost, 'balance_kobo' => $balance - $cost];
        });
    }

    /**
     * The ledger of one agent, newest first, between two days (inclusive)
     *
     * @return list<array<string, mixed>>
     */
    public function statement(string $username, \DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        [$start, $end] = self::range($from, $to);

        return $this->db->fetchAllAssociative(
            'SELECT * FROM agent_ledger WHERE username = ? AND created_at >= ? AND created_at < ? ORDER BY created_at DESC, id DESC',
            [$username, $start, $end]
        );
    }

    /** The balance at the start of a day */
    public function balanceBefore(string $username, \DateTimeImmutable $day): int
    {
        return (int) $this->db->fetchOne(
            'SELECT COALESCE(SUM(amount_kobo), 0) FROM agent_ledger WHERE username = ? AND created_at < ?',
            [$username, $day->setTime(0, 0)->format('Y-m-d H:i:s')]
        );
    }

    /**
     * The sales report: every agent with what they sold, earned and paid in
     * between two days, and their balance now
     *
     * @return list<array{username: string, commission_bp: int, phone: ?string, balance_kobo: int, vouchers: int, retail_kobo: int, commission_kobo: int, cost_kobo: int, topups_kobo: int, last_topup: ?string}>
     */
    public function report(\DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        [$start, $end] = self::range($from, $to);
        $rows = $this->db->fetchAllAssociative(<<<'SQL'
            SELECT a.username,
                   COALESCE(s.commission_bp, 0) AS commission_bp, s.phone,
                   (SELECT COALESCE(SUM(l.amount_kobo), 0) FROM agent_ledger l WHERE l.username = a.username) AS balance_kobo,
                   (SELECT COALESCE(SUM(l.vouchers), 0) FROM agent_ledger l WHERE l.username = a.username AND l.kind = 'sale' AND l.created_at >= ? AND l.created_at < ?) AS vouchers,
                   (SELECT COALESCE(SUM(l.retail_kobo), 0) FROM agent_ledger l WHERE l.username = a.username AND l.kind = 'sale' AND l.created_at >= ? AND l.created_at < ?) AS retail_kobo,
                   (SELECT COALESCE(SUM(l.commission_kobo), 0) FROM agent_ledger l WHERE l.username = a.username AND l.kind = 'sale' AND l.created_at >= ? AND l.created_at < ?) AS commission_kobo,
                   (SELECT COALESCE(SUM(l.amount_kobo), 0) FROM agent_ledger l WHERE l.username = a.username AND l.kind <> 'sale' AND l.created_at >= ? AND l.created_at < ?) AS topups_kobo,
                   (SELECT MAX(l.created_at) FROM agent_ledger l WHERE l.username = a.username AND l.kind = 'topup') AS last_topup
            FROM auth a
            LEFT JOIN agent s ON s.username = a.username
            WHERE a.role = ?
            ORDER BY a.username
            SQL, [$start, $end, $start, $end, $start, $end, $start, $end, self::ROLE]);

        return array_map(static fn (array $r) => [
            'username'        => (string) $r['username'],
            'commission_bp'   => (int) $r['commission_bp'],
            'phone'           => $r['phone'],
            'balance_kobo'    => (int) $r['balance_kobo'],
            'vouchers'        => (int) $r['vouchers'],
            'retail_kobo'     => (int) $r['retail_kobo'],
            'commission_kobo' => (int) $r['commission_kobo'],
            'cost_kobo'       => (int) $r['retail_kobo'] - (int) $r['commission_kobo'],
            'topups_kobo'     => (int) $r['topups_kobo'],
            'last_topup'      => $r['last_topup'],
        ], $rows);
    }

    private function entry(string $username, string $kind, int $amountKobo, ?string $note, ?string $by): void
    {
        $this->db->insert('agent_ledger', [
            'username'    => $username,
            'kind'        => $kind,
            'amount_kobo' => $amountKobo,
            'note'        => null === $note ? null : mb_substr($note, 0, 255),
            'created_by'  => $by,
            'created_at'  => date('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Run $work in a transaction holding the agent's row, so two sales (or a
     * sale and a correction) never spend the same money
     *
     * @template T
     *
     * @param callable(): T $work
     *
     * @return T
     */
    private function inLock(string $username, callable $work): mixed
    {
        $this->db->executeStatement(
            'INSERT IGNORE INTO agent (username, commission_bp, created_at) VALUES (?, 0, ?)',
            [$username, date('Y-m-d H:i:s')]
        );

        return $this->db->transactional(function () use ($username, $work) {
            $this->db->fetchOne('SELECT username FROM agent WHERE username = ? FOR UPDATE', [$username]);

            return $work();
        });
    }

    /** @return array{0: string, 1: string} from the start of $from to the end of $to */
    private static function range(\DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        return [$from->setTime(0, 0)->format('Y-m-d H:i:s'), $to->setTime(0, 0)->modify('+1 day')->format('Y-m-d H:i:s')];
    }
}
