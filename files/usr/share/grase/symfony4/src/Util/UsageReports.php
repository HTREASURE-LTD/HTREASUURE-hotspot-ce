<?php

namespace App\Util;

use Doctrine\DBAL\Connection;

/**
 * Usage reports from RADIUS accounting (radacct). Sessions count on the day and
 * hour they started. CoovaChilli counts octets from the customer's side:
 * Acct-Input-Octets is what the customer downloaded, Acct-Output-Octets what
 * they uploaded (as GRASE's session list has always shown them). The monthly cron condenses sessions older than
 * two months, so ranges are limited to RANGES days.
 */
class UsageReports
{
    public const RANGES = [7, 30, 90];
    public const DEFAULT_RANGE = 30;

    public function __construct(private readonly Connection $db)
    {
    }

    public static function normaliseRange(int $days): int
    {
        return in_array($days, self::RANGES, true) ? $days : self::DEFAULT_RANGE;
    }

    /** Midnight at the start of the range, $days days including today */
    public function rangeStart(int $days, ?\DateTimeImmutable $today = null): \DateTimeImmutable
    {
        return ($today ?? new \DateTimeImmutable('today'))->setTime(0, 0)->modify(sprintf('-%d days', $days - 1));
    }

    /**
     * Data used today (download + upload). Sessions that started today count in
     * full; a session that crossed midnight counts in proportion to the time it
     * ran today (radacct only keeps running totals); a session left open with
     * no update since before today (e.g. the gateway restarted) counts nothing.
     */
    public function dataToday(?\DateTimeImmutable $today = null): int
    {
        $today = ($today ?? new \DateTimeImmutable('today'))->setTime(0, 0)->format('Y-m-d H:i:s');

        return (int) round((float) $this->db->fetchOne(<<<'SQL'
            SELECT COALESCE(SUM(
                (COALESCE(t.AcctInputOctets, 0) + COALESCE(t.AcctOutputOctets, 0)) *
                CASE WHEN t.AcctStartTime >= :today THEN 1
                     ELSE TIMESTAMPDIFF(SECOND, :today, t.last_seen) / GREATEST(1, TIMESTAMPDIFF(SECOND, t.AcctStartTime, t.last_seen))
                END
            ), 0)
            FROM (
                SELECT AcctStartTime, AcctInputOctets, AcctOutputOctets,
                       COALESCE(AcctStopTime, GREATEST(COALESCE(acctupdatetime, AcctStartTime), AcctStartTime)) AS last_seen
                FROM radacct
                WHERE AcctStartTime >= :today OR AcctStopTime >= :today
                   OR (AcctStopTime IS NULL AND acctupdatetime >= :today)
            ) t
            WHERE t.AcctStartTime >= :today OR t.last_seen > :today
            SQL, ['today' => $today]));
    }

    /**
     * Totals for the range: sessions, users, devices, downloaded, uploaded, average session seconds
     */
    public function totals(\DateTimeImmutable $from): array
    {
        $row = $this->db->fetchAssociative(<<<'SQL'
            SELECT COUNT(*) AS sessions,
                   COUNT(DISTINCT UserName) AS users,
                   COUNT(DISTINCT NULLIF(CallingStationId, '')) AS devices,
                   COALESCE(SUM(AcctInputOctets), 0) AS download,
                   COALESCE(SUM(AcctOutputOctets), 0) AS upload,
                   COALESCE(AVG(AcctSessionTime), 0) AS avg_seconds
            FROM radacct WHERE AcctStartTime >= ?
            SQL, [$from->format('Y-m-d H:i:s')]);

        return array_map(static fn ($v) => (int) round((float) $v), $row);
    }

    /**
     * One row per day of the range (days without sessions included), oldest first
     */
    public function daily(\DateTimeImmutable $from, int $days): array
    {
        $rows = $this->db->fetchAllAssociativeIndexed(<<<'SQL'
            SELECT DATE(AcctStartTime) AS day,
                   COUNT(*) AS sessions,
                   COUNT(DISTINCT UserName) AS users,
                   COALESCE(SUM(AcctInputOctets), 0) AS download,
                   COALESCE(SUM(AcctOutputOctets), 0) AS upload,
                   COALESCE(SUM(AcctSessionTime), 0) AS seconds
            FROM radacct WHERE AcctStartTime >= ?
            GROUP BY DATE(AcctStartTime)
            SQL, [$from->format('Y-m-d H:i:s')]);

        $out = [];
        for ($i = 0; $i < $days; $i++) {
            $day = $from->modify("+$i days")->format('Y-m-d');
            $row = $rows[$day] ?? [];
            $out[] = [
                'day'      => $day,
                'sessions' => (int) ($row['sessions'] ?? 0),
                'users'    => (int) ($row['users'] ?? 0),
                'download' => (int) ($row['download'] ?? 0),
                'upload'   => (int) ($row['upload'] ?? 0),
                'seconds'  => (int) ($row['seconds'] ?? 0),
            ];
        }

        return $out;
    }

    /**
     * Sessions started in each hour of the day (0-23) over the range
     *
     * @return int[] 24 values
     */
    public function hourly(\DateTimeImmutable $from): array
    {
        $rows = $this->db->fetchAllKeyValue(
            'SELECT HOUR(AcctStartTime), COUNT(*) FROM radacct WHERE AcctStartTime >= ? GROUP BY HOUR(AcctStartTime)',
            [$from->format('Y-m-d H:i:s')]
        );
        $out = array_fill(0, 24, 0);
        foreach ($rows as $hour => $count) {
            $out[(int) $hour] = (int) $count;
        }

        return $out;
    }

    /**
     * Users with the most data (download + upload) in the range
     */
    public function topUsers(\DateTimeImmutable $from, int $limit = 10): array
    {
        return $this->db->fetchAllAssociative(sprintf(<<<'SQL'
            SELECT a.UserName AS username,
                   (SELECT g.name FROM radusergroup ug JOIN `groups` g ON g.id = ug.GroupName
                     WHERE ug.UserName = a.UserName ORDER BY ug.priority LIMIT 1) AS group_name,
                   COUNT(*) AS sessions,
                   COALESCE(SUM(a.AcctInputOctets), 0) AS download,
                   COALESCE(SUM(a.AcctOutputOctets), 0) AS upload,
                   COALESCE(SUM(a.AcctOutputOctets), 0) + COALESCE(SUM(a.AcctInputOctets), 0) AS total,
                   COALESCE(SUM(a.AcctSessionTime), 0) AS seconds
            FROM radacct a WHERE a.AcctStartTime >= ?
            GROUP BY a.UserName
            ORDER BY total DESC, sessions DESC
            LIMIT %d
            SQL, max(1, $limit)), [$from->format('Y-m-d H:i:s')]);
    }

    /**
     * Data and sessions per group (the user's first group) in the range
     */
    public function groups(\DateTimeImmutable $from): array
    {
        return $this->db->fetchAllAssociative(<<<'SQL'
            SELECT COALESCE(t.group_name, '') AS group_name,
                   COUNT(*) AS sessions, COUNT(DISTINCT t.UserName) AS users,
                   SUM(t.download) AS download, SUM(t.upload) AS upload
            FROM (
                SELECT a.UserName,
                       (SELECT g.name FROM radusergroup ug JOIN `groups` g ON g.id = ug.GroupName
                         WHERE ug.UserName = a.UserName ORDER BY ug.priority LIMIT 1) AS group_name,
                       COALESCE(a.AcctInputOctets, 0) AS download, COALESCE(a.AcctOutputOctets, 0) AS upload
                FROM radacct a WHERE a.AcctStartTime >= ?
            ) t
            GROUP BY t.group_name
            ORDER BY SUM(t.download) + SUM(t.upload) DESC
            SQL, [$from->format('Y-m-d H:i:s')]);
    }
}
