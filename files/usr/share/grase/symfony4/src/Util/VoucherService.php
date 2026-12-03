<?php

namespace App\Util;

use App\Entity\Radius\Group;
use App\Entity\Radius\User;
use App\Entity\UpdateUserData;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Batches of vouchers: hotspot accounts created together for one group, to be
 * printed as tickets and handed out. Batch details are in voucher_batch; the
 * members are in the GRASE 3 `batch` table (batchID, UserName), so batches
 * from an upgraded GRASE 3 install are listed too.
 */
class VoucherService
{
    public const MAX_PER_BATCH = 500;

    /** No look-alike characters (0/o, 1/l/i): tickets are typed in by hand */
    private const USERNAME_ALPHABET = 'abcdefghjkmnpqrstuvwxyz23456789';
    private const PASSWORD_ALPHABET = '23456789abcdefghjkmnpqrstuvwxyz';

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Connection $db,
    ) {
    }

    /**
     * Create a batch of vouchers in a group; limits come from the group, as for
     * a new user left on "Inherit from Group".
     *
     * @return int the batch id
     */
    public function createBatch(
        string $name,
        Group $group,
        int $quantity,
        string $prefix = '',
        int $usernameLength = 6,
        int $passwordLength = 6,
        ?string $createdBy = null,
        ?int $priceKobo = null,
    ): int {
        if ($quantity < 1 || $quantity > self::MAX_PER_BATCH) {
            throw new \InvalidArgumentException('Quantity must be between 1 and ' . self::MAX_PER_BATCH);
        }
        $prefix = strtolower(trim($prefix));
        if ('' !== $prefix && !preg_match('/^[a-z0-9]{1,10}$/', $prefix)) {
            throw new \InvalidArgumentException('Prefix may only use letters and digits (up to 10)');
        }

        $this->db->insert('voucher_batch', [
            'name'       => $name,
            'group_name' => $group->getName(),
            'created_at' => (new \DateTimeImmutable())->format('Y-m-d H:i:s'),
            'created_by' => $createdBy,
            'price_kobo' => $priceKobo,
        ]);
        $batchId = (int) $this->db->lastInsertId();

        $taken = [];
        for ($i = 0; $i < $quantity; $i++) {
            [$username] = $this->createAccount($group, $name, $prefix, $usernameLength, $passwordLength, $taken);
            $taken[$username] = true;

            $this->db->insert('batch', ['batchID' => $batchId, 'UserName' => $username]);
        }

        return $batchId;
    }

    /**
     * Create one hotspot account in a group with a random username and password;
     * limits come from the group, as for a new user left on "Inherit from Group".
     *
     * @return array{0: string, 1: string} username and password
     */
    public function createAccount(
        Group $group,
        string $comment,
        string $prefix = '',
        int $usernameLength = 6,
        int $passwordLength = 6,
        array $taken = [],
    ): array {
        $username = $this->uniqueUsername(strtolower($prefix), $usernameLength, $taken);
        $password = self::randomString(self::PASSWORD_ALPHABET, $passwordLength);

        $user = new User();
        $user->setUsername($username);
        $data = new UpdateUserData();
        $data->username = $username;
        $data->comment = $comment;
        $data->password = $password;
        $data->primaryGroup = $group;
        $data->updateUser($user, $this->em, true);

        return [$username, $password];
    }

    /**
     * All batches, newest first, with how many vouchers have been used
     */
    public function listBatches(?string $createdBy = null): array
    {
        return $this->db->fetchAllAssociative(sprintf(<<<'SQL'
            SELECT b.batchID AS id,
                   COALESCE(v.name, CONCAT('Batch ', b.batchID)) AS name,
                   v.group_name, v.created_at, v.created_by, v.price_kobo,
                   COUNT(*) AS total,
                   SUM(EXISTS (SELECT 1 FROM radacct a WHERE a.UserName = b.UserName)) AS used
            FROM batch b
            LEFT JOIN voucher_batch v ON v.id = b.batchID
            %s
            GROUP BY b.batchID, v.name, v.group_name, v.created_at, v.created_by, v.price_kobo
            ORDER BY COALESCE(v.created_at, '1970-01-01') DESC, b.batchID DESC
            SQL, null === $createdBy ? '' : 'WHERE v.created_by = ?'), null === $createdBy ? [] : [$createdBy]);
    }

    /**
     * Vouchers created today per staff account: batches, vouchers, their value
     * (when the batch has a price) and how many have been used so far
     *
     * @return list<array{created_by: string, batches: int, vouchers: int, value_kobo: int, used: int}>
     */
    public function todaysSales(?string $createdBy = null): array
    {
        $rows = $this->db->fetchAllAssociative(sprintf(<<<'SQL'
            SELECT COALESCE(v.created_by, '') AS created_by,
                   COUNT(DISTINCT v.id) AS batches,
                   COUNT(*) AS vouchers,
                   COALESCE(SUM(v.price_kobo), 0) AS value_kobo,
                   SUM(EXISTS (SELECT 1 FROM radacct a WHERE a.UserName = b.UserName)) AS used
            FROM voucher_batch v
            JOIN batch b ON b.batchID = v.id
            WHERE v.created_at >= CURDATE() %s
            GROUP BY v.created_by
            ORDER BY value_kobo DESC, vouchers DESC
            SQL, null === $createdBy ? '' : 'AND v.created_by = ?'), null === $createdBy ? [] : [$createdBy]);

        return array_map(static fn (array $r) => [
            'created_by' => (string) $r['created_by'],
            'batches'    => (int) $r['batches'],
            'vouchers'   => (int) $r['vouchers'],
            'value_kobo' => (int) $r['value_kobo'],
            'used'       => (int) $r['used'],
        ], $rows);
    }

    /**
     * End of day: the batches each staff account made on one day, for counting
     * the cash drawer. Only batches with a price add to the cash total.
     *
     * @return list<array{created_by: string, batches: list<array{id: int, name: string, group_name: ?string, created_at: string, vouchers: int, price_kobo: ?int, value_kobo: int, used: int}>, vouchers: int, value_kobo: int, unpriced: int, used: int}>
     */
    public function endOfDay(\DateTimeImmutable $day, ?string $createdBy = null): array
    {
        $from = $day->setTime(0, 0)->format('Y-m-d H:i:s');
        $to = $day->setTime(0, 0)->modify('+1 day')->format('Y-m-d H:i:s');
        $params = [$from, $to];
        if (null !== $createdBy) {
            $params[] = $createdBy;
        }
        $rows = $this->db->fetchAllAssociative(sprintf(<<<'SQL'
            SELECT v.id, v.name, v.group_name, v.created_at, COALESCE(v.created_by, '') AS created_by, v.price_kobo,
                   COUNT(b.UserName) AS vouchers,
                   SUM(EXISTS (SELECT 1 FROM radacct a WHERE a.UserName = b.UserName)) AS used
            FROM voucher_batch v
            JOIN batch b ON b.batchID = v.id
            WHERE v.created_at >= ? AND v.created_at < ? %s
            GROUP BY v.id, v.name, v.group_name, v.created_at, v.created_by, v.price_kobo
            ORDER BY created_by, v.created_at, v.id
            SQL, null === $createdBy ? '' : 'AND v.created_by = ?'), $params);

        $staff = [];
        foreach ($rows as $r) {
            $who = (string) $r['created_by'];
            $count = (int) $r['vouchers'];
            $price = null === $r['price_kobo'] ? null : (int) $r['price_kobo'];
            $staff[$who] ??= ['created_by' => $who, 'batches' => [], 'vouchers' => 0, 'value_kobo' => 0, 'unpriced' => 0, 'used' => 0];
            $staff[$who]['batches'][] = [
                'id' => (int) $r['id'], 'name' => (string) $r['name'], 'group_name' => $r['group_name'], 'created_at' => (string) $r['created_at'],
                'vouchers' => $count, 'price_kobo' => $price, 'value_kobo' => null === $price ? 0 : $price * $count, 'used' => (int) $r['used'],
            ];
            $staff[$who]['vouchers'] += $count;
            $staff[$who]['value_kobo'] += null === $price ? 0 : $price * $count;
            $staff[$who]['unpriced'] += null === $price ? $count : 0;
            $staff[$who]['used'] += (int) $r['used'];
        }

        return array_values($staff);
    }

    /** Staff accounts that can make vouchers, for choosing whose report to see */
    public function staffNames(): array
    {
        return array_map('strval', $this->db->fetchFirstColumn('SELECT username FROM auth ORDER BY username'));
    }

    public function getBatch(int $id): ?array
    {
        $batch = $this->db->fetchAssociative(
            'SELECT id, name, group_name, created_at, created_by, price_kobo FROM voucher_batch WHERE id = ?',
            [$id]
        );
        if (false === $batch) {
            // GRASE 3 batch without details
            if (!$this->db->fetchOne('SELECT 1 FROM batch WHERE batchID = ? LIMIT 1', [$id])) {
                return null;
            }
            $batch = ['id' => $id, 'name' => 'Batch ' . $id, 'group_name' => null, 'created_at' => null, 'created_by' => null, 'price_kobo' => null];
        }

        return $batch;
    }

    /**
     * Vouchers in a batch with their password, group, limits and whether used
     */
    public function getVouchers(int $batchId): array
    {
        return $this->db->fetchAllAssociative(<<<'SQL'
            SELECT b.UserName AS username,
                   (SELECT c.Value FROM radcheck c WHERE c.UserName = b.UserName AND c.Attribute = 'Cleartext-Password' LIMIT 1) AS password,
                   (SELECT c.Value FROM radcheck c WHERE c.UserName = b.UserName AND c.Attribute = 'Max-Octets' LIMIT 1) AS max_octets,
                   (SELECT c.Value FROM radcheck c WHERE c.UserName = b.UserName AND c.Attribute = 'Max-All-Session' LIMIT 1) AS max_seconds,
                   (SELECT g.name FROM radusergroup ug JOIN `groups` g ON g.id = ug.GroupName WHERE ug.UserName = b.UserName ORDER BY ug.priority LIMIT 1) AS group_name,
                   EXISTS (SELECT 1 FROM radacct a WHERE a.UserName = b.UserName) AS used
            FROM batch b
            WHERE b.batchID = ?
            ORDER BY b.UserName
            SQL, [$batchId]);
    }

    /** One account with a password, in the shape of getVouchers() rows; null when there is none */
    public function getVoucher(string $username): ?array
    {
        return $this->db->fetchAssociative(<<<'SQL'
            SELECT u.UserName AS username,
                   c.Value AS password,
                   (SELECT x.Value FROM radcheck x WHERE x.UserName = u.UserName AND x.Attribute = 'Max-Octets' LIMIT 1) AS max_octets,
                   (SELECT x.Value FROM radcheck x WHERE x.UserName = u.UserName AND x.Attribute = 'Max-All-Session' LIMIT 1) AS max_seconds,
                   (SELECT g.name FROM radusergroup ug JOIN `groups` g ON g.id = ug.GroupName WHERE ug.UserName = u.UserName ORDER BY ug.priority LIMIT 1) AS group_name,
                   EXISTS (SELECT 1 FROM radacct a WHERE a.UserName = u.UserName) AS used
            FROM users u
            JOIN radcheck c ON c.UserName = u.UserName AND c.Attribute = 'Cleartext-Password'
            WHERE u.UserName = ?
            LIMIT 1
            SQL, [$username]) ?: null;
    }

    private function uniqueUsername(string $prefix, int $length, array $taken): string
    {
        for ($attempt = 0; $attempt < 50; $attempt++) {
            $candidate = $prefix . self::randomString(self::USERNAME_ALPHABET, $length);
            if (!isset($taken[$candidate])
                && !$this->db->fetchOne('SELECT 1 FROM users WHERE UserName = ?', [$candidate])) {
                return $candidate;
            }
        }
        throw new \RuntimeException('Could not find a free username; use a longer username length');
    }

    /** Cryptographically random string (vouchers are bearer credentials) */
    public static function randomString(string $alphabet, int $length): string
    {
        $max = strlen($alphabet) - 1;
        $out = '';
        for ($i = 0; $i < $length; $i++) {
            $out .= $alphabet[random_int(0, $max)];
        }

        return $out;
    }
}
