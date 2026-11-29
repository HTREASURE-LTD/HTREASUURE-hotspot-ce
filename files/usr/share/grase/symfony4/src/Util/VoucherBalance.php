<?php

namespace App\Util;

use App\Entity\Radius\Check;
use Doctrine\DBAL\Connection;

/**
 * What is left on a voucher, for customers who are not logged in (portal
 * "Check what's left"). Uses the same sums as the FreeRADIUS quota counters
 * (sqlcounter.conf: time_noreset, chillispot_max_bytes_noreset), so the answer
 * matches what the next login gets.
 */
class VoucherBalance
{
    public function __construct(private readonly Connection $db)
    {
    }

    /**
     * @return array{
     *     username: string, locked: bool, expired: bool, expires: ?string, activates_on_login: ?string,
     *     time_limit: ?int, time_left: ?int, data_limit: ?int, data_left: ?int, used_up: bool
     * }|null null when the username or password is wrong
     */
    public function check(string $username, string $password, ?\DateTimeImmutable $now = null): ?array
    {
        $username = trim($username);
        if ('' === $username || '' === $password || strlen($username) > 64 || strlen($password) > 128) {
            return null;
        }
        $rows = $this->db->fetchAllAssociative('SELECT Attribute, op, Value FROM radcheck WHERE UserName = ?', [$username]);
        $check = [];
        foreach ($rows as $row) {
            $check[$row['Attribute']] ??= (string) $row['Value'];
        }
        // Same answer for "no such voucher" and "wrong password"
        if (!isset($check['Cleartext-Password']) || !hash_equals($check['Cleartext-Password'], $password)) {
            return null;
        }
        $now ??= new \DateTimeImmutable((string) $this->db->fetchOne('SELECT NOW()'));

        $used = $this->db->fetchAssociative(
            'SELECT COALESCE(SUM(AcctSessionTime), 0) AS seconds, COALESCE(SUM(AcctInputOctets), 0) + COALESCE(SUM(AcctOutputOctets), 0) AS octets
             FROM radacct WHERE UserName = ?',
            [$username]
        ) ?: ['seconds' => 0, 'octets' => 0];

        $timeLimit = isset($check[Check::MAX_ALL_SESSION]) ? (int) $check[Check::MAX_ALL_SESSION] : null;
        $dataLimit = isset($check[Check::MAX_OCTETS]) ? (int) $check[Check::MAX_OCTETS] : null;
        $timeLeft = null === $timeLimit ? null : max(0, $timeLimit - (int) $used['seconds']);
        $dataLeft = null === $dataLimit ? null : max(0, $dataLimit - (int) $used['octets']);

        $expires = null;
        if (isset($check[Check::EXPIRATION])) {
            $date = \DateTimeImmutable::createFromFormat('F d Y H:i:s', $check[Check::EXPIRATION])
                ?: (false !== strtotime($check[Check::EXPIRATION]) ? new \DateTimeImmutable($check[Check::EXPIRATION]) : null);
            $expires = $date?->format('Y-m-d H:i');
        }
        $expired = null !== $expires && $expires <= $now->format('Y-m-d H:i');

        return [
            'username'           => $username,
            'locked'             => (($check[Check::AUTH_TYPE] ?? '') === Check::AUTH_TYPE_VALUE_REJECT),
            'expired'            => $expired,
            'expires'            => $expires,
            // "Valid for N after first login": the clock starts at the first login
            'activates_on_login' => null === $expires ? ($check[Check::GRASE_EXPIRE_AFTER] ?? null) : null,
            'time_limit'         => $timeLimit,
            'time_left'          => $timeLeft,
            'data_limit'         => $dataLimit,
            'data_left'          => $dataLeft,
            'used_up'            => 0 === $timeLeft || 0 === $dataLeft,
        ];
    }
}
