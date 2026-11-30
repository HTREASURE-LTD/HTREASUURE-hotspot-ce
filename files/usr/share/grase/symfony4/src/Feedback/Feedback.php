<?php

namespace App\Feedback;

use App\Entity\Setting;
use App\Util\SettingsUtils;
use Doctrine\DBAL\Connection;

/**
 * Customer feedback from the portal: a 1-5 rating and an optional comment.
 * Only customers who are online can send it: the hotspot looks up their
 * session by the address the request comes from, so a rating is always tied to
 * a real voucher. One per voucher per day (sending again replaces it).
 */
class Feedback
{
    public const MAX_COMMENT = 500;

    public function __construct(
        private readonly Connection $db,
        private readonly SettingsUtils $settings,
    ) {
    }

    public function isEnabled(): bool
    {
        $value = $this->settings->getSettingValue(Setting::FEEDBACK_ENABLED);

        return null === $value || (bool) $value;
    }

    /**
     * @return string|null null when saved, otherwise the reason (not_online, invalid)
     */
    public function submit(?string $clientIp, int $rating, string $comment): ?string
    {
        if ($rating < 1 || $rating > 5) {
            return 'invalid';
        }
        if (null === $clientIp || false === filter_var($clientIp, FILTER_VALIDATE_IP)) {
            return 'not_online';
        }
        $session = $this->db->fetchAssociative(
            'SELECT UserName, CallingStationId FROM radacct WHERE FramedIPAddress = ? AND AcctStopTime IS NULL
             ORDER BY AcctStartTime DESC LIMIT 1',
            [$clientIp]
        );
        if (false === $session || '' === (string) $session['UserName']) {
            return 'not_online';
        }
        $comment = trim(preg_replace('/[\x00-\x09\x0B-\x1F\x7F]/u', '', $comment) ?? '');
        $mac = strtoupper(str_replace(':', '-', (string) $session['CallingStationId']));
        $this->db->executeStatement(
            'INSERT INTO feedback (username, mac, day, rating, comment, created_at) VALUES (?, ?, CURDATE(), ?, ?, NOW())
             ON DUPLICATE KEY UPDATE rating = VALUES(rating), comment = VALUES(comment), created_at = VALUES(created_at), mac = VALUES(mac)',
            [
                (string) $session['UserName'],
                1 === preg_match('/^([0-9A-F]{2}-){5}[0-9A-F]{2}$/', $mac) ? $mac : null,
                $rating,
                '' === $comment ? null : mb_substr($comment, 0, self::MAX_COMMENT),
            ]
        );

        return null;
    }

    /**
     * @return array{count: int, average: ?float, stars: array<int, int>, previous_average: ?float}
     */
    public function summary(int $days = 30): array
    {
        $rows = $this->db->fetchAllKeyValue(
            'SELECT rating, COUNT(*) FROM feedback WHERE created_at >= CURDATE() - INTERVAL ? DAY GROUP BY rating',
            [$days - 1]
        );
        $stars = [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0];
        foreach ($rows as $rating => $count) {
            $stars[(int) $rating] = (int) $count;
        }
        $count = array_sum($stars);
        $previous = $this->db->fetchOne(
            'SELECT AVG(rating) FROM feedback WHERE created_at >= CURDATE() - INTERVAL ? DAY AND created_at < CURDATE() - INTERVAL ? DAY',
            [2 * $days - 1, $days - 1]
        );

        return [
            'count'            => $count,
            'average'          => $count > 0 ? round(array_sum(array_map(static fn ($r, $c) => $r * $c, array_keys($stars), $stars)) / $count, 1) : null,
            'stars'            => $stars,
            'previous_average' => null === $previous || false === $previous ? null : round((float) $previous, 1),
        ];
    }

    /**
     * Average per week, the last $weeks weeks (Monday first), oldest first
     *
     * @return list<array{week: string, average: ?float, count: int}>
     */
    public function weekly(int $weeks = 8): array
    {
        $start = (new \DateTimeImmutable('monday this week'))->modify('-' . ($weeks - 1) . ' weeks');
        $rows = $this->db->fetchAllAssociative(
            "SELECT DATE_FORMAT(DATE_SUB(DATE(created_at), INTERVAL WEEKDAY(created_at) DAY), '%Y-%m-%d') AS week,
                    AVG(rating) AS average, COUNT(*) AS count
             FROM feedback WHERE created_at >= ? GROUP BY week",
            [$start->format('Y-m-d')]
        );
        $byWeek = array_column($rows, null, 'week');
        $out = [];
        for ($i = 0; $i < $weeks; $i++) {
            $week = $start->modify("+$i weeks")->format('Y-m-d');
            $out[] = [
                'week'    => $week,
                'average' => isset($byWeek[$week]) ? round((float) $byWeek[$week]['average'], 1) : null,
                'count'   => (int) ($byWeek[$week]['count'] ?? 0),
            ];
        }

        return $out;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function recent(int $limit = 50, ?int $maxRating = null, bool $withComment = false): array
    {
        $where = [];
        $params = [];
        if (null !== $maxRating) {
            $where[] = 'rating <= ?';
            $params[] = $maxRating;
        }
        if ($withComment) {
            $where[] = 'comment IS NOT NULL';
        }
        $sql = 'SELECT username, mac, rating, comment, created_at FROM feedback'
            . ([] === $where ? '' : ' WHERE ' . implode(' AND ', $where))
            . sprintf(' ORDER BY created_at DESC, id DESC LIMIT %d', max(1, $limit));

        return $this->db->fetchAllAssociative($sql, $params);
    }
}
