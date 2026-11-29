<?php

namespace App\Report;

use Doctrine\DBAL\Connection;

/**
 * One day's figures for the daily sales email: sales by plan and provider, and
 * how the Wi-Fi was used. Dates are the server's (system time zone).
 */
class DailySummary
{
    public function __construct(private readonly Connection $db)
    {
    }

    /**
     * @return array{
     *   date: string,
     *   sales: array{count: int, total_kobo: int, topups: int, failed: int},
     *   plans: list<array{plan: string, count: int, total_kobo: int}>,
     *   providers: list<array{provider: string, count: int, total_kobo: int}>,
     *   previous_total_kobo: int,
     *   sms: array{sent: int, failed: int},
     *   usage: array{sessions: int, users: int, devices: int, bytes: int, busiest_hour: ?int},
     * }
     */
    public function forDay(\DateTimeImmutable $day): array
    {
        $from = $day->setTime(0, 0)->format('Y-m-d H:i:s');
        $to = $day->setTime(0, 0)->modify('+1 day')->format('Y-m-d H:i:s');
        $prevFrom = $day->setTime(0, 0)->modify('-1 day')->format('Y-m-d H:i:s');

        $sales = $this->db->fetchAssociative(
            "SELECT COUNT(CASE WHEN status = 'paid' AND paid_at >= :f AND paid_at < :t THEN 1 END) AS count,
                    COALESCE(SUM(CASE WHEN status = 'paid' AND paid_at >= :f AND paid_at < :t THEN amount_kobo END), 0) AS total_kobo,
                    COUNT(CASE WHEN status = 'paid' AND paid_at >= :f AND paid_at < :t AND topup_username IS NOT NULL AND topup_username <> '' THEN 1 END) AS topups,
                    COUNT(CASE WHEN status = 'failed' AND created_at >= :f AND created_at < :t THEN 1 END) AS failed,
                    COALESCE(SUM(CASE WHEN status = 'paid' AND paid_at >= :p AND paid_at < :f THEN amount_kobo END), 0) AS previous_total_kobo,
                    COUNT(CASE WHEN sms_status = 'sent' AND paid_at >= :f AND paid_at < :t THEN 1 END) AS sms_sent,
                    COUNT(CASE WHEN sms_status = 'failed' AND paid_at >= :f AND paid_at < :t THEN 1 END) AS sms_failed
             FROM payment WHERE created_at >= :p - INTERVAL 1 DAY OR paid_at >= :p",
            ['f' => $from, 't' => $to, 'p' => $prevFrom]
        );
        $plans = $this->db->fetchAllAssociative(
            "SELECT plan_name AS plan, COUNT(*) AS count, SUM(amount_kobo) AS total_kobo FROM payment
             WHERE status = 'paid' AND paid_at >= ? AND paid_at < ? GROUP BY plan_name ORDER BY total_kobo DESC, plan_name",
            [$from, $to]
        );
        $providers = $this->db->fetchAllAssociative(
            "SELECT provider, COUNT(*) AS count, SUM(amount_kobo) AS total_kobo FROM payment
             WHERE status = 'paid' AND paid_at >= ? AND paid_at < ? GROUP BY provider ORDER BY total_kobo DESC",
            [$from, $to]
        );
        $usage = $this->db->fetchAssociative(
            "SELECT COUNT(*) AS sessions, COUNT(DISTINCT UserName) AS users,
                    COUNT(DISTINCT NULLIF(CallingStationId, '')) AS devices,
                    COALESCE(SUM(AcctInputOctets), 0) + COALESCE(SUM(AcctOutputOctets), 0) AS bytes
             FROM radacct WHERE AcctStartTime >= ? AND AcctStartTime < ?",
            [$from, $to]
        );
        $busiest = $this->db->fetchOne(
            'SELECT HOUR(AcctStartTime) FROM radacct WHERE AcctStartTime >= ? AND AcctStartTime < ?
             GROUP BY HOUR(AcctStartTime) ORDER BY COUNT(*) DESC, HOUR(AcctStartTime) LIMIT 1',
            [$from, $to]
        );
        $int = static fn (array $rows) => array_map(static fn (array $r) => array_map(
            static fn ($v) => is_numeric($v) ? (int) $v : (string) $v, $r
        ), $rows);

        return [
            'date'                => $day->format('Y-m-d'),
            'sales'               => [
                'count' => (int) $sales['count'], 'total_kobo' => (int) $sales['total_kobo'],
                'topups' => (int) $sales['topups'], 'failed' => (int) $sales['failed'],
            ],
            'plans'               => $int($plans),
            'providers'           => $int($providers),
            'previous_total_kobo' => (int) $sales['previous_total_kobo'],
            'sms'                 => ['sent' => (int) $sales['sms_sent'], 'failed' => (int) $sales['sms_failed']],
            'usage'               => [
                'sessions' => (int) $usage['sessions'], 'users' => (int) $usage['users'], 'devices' => (int) $usage['devices'],
                'bytes' => (int) $usage['bytes'], 'busiest_hour' => false === $busiest ? null : (int) $busiest,
            ],
        ];
    }
}
