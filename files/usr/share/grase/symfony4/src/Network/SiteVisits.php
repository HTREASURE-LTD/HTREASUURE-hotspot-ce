<?php

namespace App\Network;

use App\Entity\Setting;
use App\Util\SettingsUtils;
use Doctrine\DBAL\Connection;

/**
 * Site visits: the sites (DNS names) each logged-in voucher looks up.
 *
 * The gateway's DNS resolver for hotspot clients (dnsmasq, ht-hotspot-dns) logs
 * every query; /usr/local/sbin/ht-hotspot-site-visits feeds new log lines to
 * `grase:site-visits:import` every minute. Each query is matched to the RADIUS
 * session that had the client's IP at that moment, so only logged-in customers
 * are recorded. One row per voucher, site and hour, with a count.
 *
 * Most sites use HTTPS, so this shows which sites were opened, not which pages.
 */
class SiteVisits
{
    public const DEFAULT_DAYS = 90;
    public const MAX_DAYS = 730;
    public const PAGE_SIZE = 100;

    /** Query types worth recording; the others (PTR, TXT, SRV …) are background noise */
    private const TYPES = ['A', 'AAAA'];

    /** Names that are never a visit */
    private const IGNORED_SUFFIXES = ['.arpa', '.lan', '.local', '.localdomain', '.home.arpa', '.internal'];

    public function __construct(
        private readonly Connection $db,
        private readonly SettingsUtils $settings,
    ) {
    }

    public function isEnabled(): bool
    {
        $value = $this->settings->getSettingValue(Setting::SITE_VISITS_ENABLED);

        return null === $value || (bool) $value;
    }

    public function retentionDays(): int
    {
        $days = (int) $this->settings->getSettingValue(Setting::SITE_VISITS_DAYS);

        return $days >= 1 && $days <= self::MAX_DAYS ? $days : self::DEFAULT_DAYS;
    }

    /**
     * Parse one dnsmasq log line ("log-queries=extra"):
     *   Nov 29 16:06:48 dnsmasq[3898]: 2 10.1.0.2/41628 query[A] www.example.com from 10.1.0.2
     *
     * @return array{time: string, type: string, domain: string, ip: string}|null time is "Y-m-d H:i:s" (server time)
     */
    public static function parseLine(string $line, \DateTimeImmutable $now): ?array
    {
        if (1 !== preg_match(
            '/^([A-Z][a-z]{2})\s+(\d{1,2}) (\d{2}:\d{2}:\d{2}) dnsmasq\[\d+\]: (?:\d+ \S+ )?query\[([A-Z0-9]+)\] (\S+) from (\d{1,3}(?:\.\d{1,3}){3})$/',
            rtrim($line),
            $m
        )) {
            return null;
        }
        [, $mon, $day, $time, $type, $domain, $ip] = $m;
        // The log has no year: take this year, or last year for a December line read in January
        $date = \DateTimeImmutable::createFromFormat('!Y M j H:i:s', $now->format('Y') . " $mon $day $time");
        if (false === $date) {
            return null;
        }
        if ($date > $now->modify('+1 day')) {
            $date = $date->modify('-1 year');
        }

        return ['time' => $date->format('Y-m-d H:i:s'), 'type' => $type, 'domain' => strtolower(rtrim($domain, '.')), 'ip' => $ip];
    }

    public static function isRecordable(string $type, string $domain): bool
    {
        if (!in_array($type, self::TYPES, true) || !str_contains($domain, '.') || strlen($domain) > 253) {
            return false;
        }
        if (1 !== preg_match('/^[a-z0-9_]([a-z0-9_-]{0,62}\.)*[a-z0-9_-]{1,63}$/', $domain)) {
            return false;
        }
        foreach (self::IGNORED_SUFFIXES as $suffix) {
            if (str_ends_with($domain, $suffix)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Import dnsmasq log lines
     *
     * @param iterable<string> $lines
     *
     * @return array{lines: int, recorded: int, anonymous: int}
     */
    public function import(iterable $lines, ?\DateTimeImmutable $now = null): array
    {
        $now ??= new \DateTimeImmutable((string) $this->db->fetchOne('SELECT NOW()'));
        $stats = ['lines' => 0, 'recorded' => 0, 'anonymous' => 0];
        $enabled = $this->isEnabled();
        $sessions = [];
        foreach ($lines as $line) {
            $stats['lines']++;
            if (!$enabled || null === ($q = self::parseLine($line, $now)) || !self::isRecordable($q['type'], $q['domain'])) {
                continue;
            }
            $session = $this->sessionAt($q['ip'], $q['time'], $sessions);
            if (null === $session) {
                $stats['anonymous']++; // not logged in (yet): not recorded

                continue;
            }
            $this->db->executeStatement(
                'INSERT INTO site_visit (username, mac, ip, domain, hour_start, first_seen, last_seen, hits)
                 VALUES (?, ?, ?, ?, ?, ?, ?, 1)
                 ON DUPLICATE KEY UPDATE hits = hits + 1,
                     first_seen = LEAST(first_seen, VALUES(first_seen)),
                     last_seen = GREATEST(last_seen, VALUES(last_seen)),
                     mac = COALESCE(VALUES(mac), mac), ip = VALUES(ip)',
                [$session['username'], $session['mac'], $q['ip'], $q['domain'], substr($q['time'], 0, 13) . ':00:00', $q['time'], $q['time']]
            );
            $stats['recorded']++;
        }

        return $stats;
    }

    /**
     * The RADIUS session that had this IP at this time (cached per IP while it still matches)
     *
     * @param array<string, array{username: string, mac: ?string, start: string, stop: ?string}|null> $cache
     *
     * @return array{username: string, mac: ?string}|null
     */
    private function sessionAt(string $ip, string $time, array &$cache): ?array
    {
        $hit = $cache[$ip] ?? null;
        if (null !== $hit && $hit['start'] <= $time && (null === $hit['stop'] || $hit['stop'] >= $time)) {
            return $hit;
        }
        $row = $this->db->fetchAssociative(
            'SELECT UserName, CallingStationId, AcctStartTime, AcctStopTime FROM radacct
             WHERE FramedIPAddress = ? AND AcctStartTime <= ? AND (AcctStopTime IS NULL OR AcctStopTime >= ?)
             ORDER BY AcctStartTime DESC LIMIT 1',
            [$ip, $time, $time]
        );
        if (false === $row || '' === (string) $row['UserName']) {
            return null;
        }
        $mac = strtoupper(str_replace(':', '-', (string) $row['CallingStationId']));

        return $cache[$ip] = [
            'username' => (string) $row['UserName'],
            'mac'      => 1 === preg_match('/^([0-9A-F]{2}-){5}[0-9A-F]{2}$/', $mac) ? $mac : null,
            'start'    => (string) $row['AcctStartTime'],
            'stop'     => null === $row['AcctStopTime'] ? null : (string) $row['AcctStopTime'],
        ];
    }

    /**
     * Delete visits older than the retention period
     */
    public function purge(): int
    {
        return $this->db->executeStatement(
            'DELETE FROM site_visit WHERE last_seen < NOW() - INTERVAL ? DAY',
            [$this->retentionDays()]
        );
    }

    /**
     * @param array{user?: ?string, q?: ?string, from: string, to: string} $filter dates "Y-m-d", inclusive
     *
     * @return array{0: string, 1: array<int, mixed>}
     */
    private function where(array $filter): array
    {
        $sql = 'last_seen >= ? AND first_seen < ? + INTERVAL 1 DAY';
        $params = [$filter['from'] . ' 00:00:00', $filter['to'] . ' 00:00:00'];
        if ('' !== trim((string) ($filter['user'] ?? ''))) {
            $sql .= ' AND username = ?';
            $params[] = trim((string) $filter['user']);
        }
        if ('' !== trim((string) ($filter['q'] ?? ''))) {
            $sql .= ' AND domain LIKE ?';
            $params[] = '%' . addcslashes(strtolower(trim((string) $filter['q'])), '%_\\') . '%';
        }

        return [$sql, $params];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function search(array $filter, int $page = 1, ?int $limit = self::PAGE_SIZE): array
    {
        [$where, $params] = $this->where($filter);
        $sql = "SELECT username, mac, ip, domain, first_seen, last_seen, hits FROM site_visit WHERE $where ORDER BY last_seen DESC, id DESC";
        if (null !== $limit) {
            $sql .= sprintf(' LIMIT %d OFFSET %d', $limit, max(0, $page - 1) * $limit);
        }

        return $this->db->fetchAllAssociative($sql, $params);
    }

    public function count(array $filter): int
    {
        [$where, $params] = $this->where($filter);

        return (int) $this->db->fetchOne("SELECT COUNT(*) FROM site_visit WHERE $where", $params);
    }

    /**
     * Most visited sites (by the main part of the name, e.g. facebook.com)
     *
     * @return array<int, array{site: string, hits: int, users: int}>
     */
    public function topSites(array $filter, int $limit = 10): array
    {
        [$where, $params] = $this->where($filter);
        $rows = $this->db->fetchAllAssociative("SELECT username, domain, hits FROM site_visit WHERE $where", $params);
        $sites = [];
        foreach ($rows as $row) {
            $site = self::siteOf((string) $row['domain']);
            $sites[$site]['hits'] = ($sites[$site]['hits'] ?? 0) + (int) $row['hits'];
            $sites[$site]['users'][$row['username']] = true;
        }
        uasort($sites, static fn (array $a, array $b) => $b['hits'] <=> $a['hits']);
        $top = [];
        foreach (array_slice($sites, 0, $limit, true) as $site => $data) {
            $top[] = ['site' => (string) $site, 'hits' => $data['hits'], 'users' => count($data['users'])];
        }

        return $top;
    }

    /**
     * The registrable part of a name, roughly: the last two labels, or three for
     * second-level country domains (www.example.com.ng → example.com.ng)
     */
    public static function siteOf(string $domain): string
    {
        $labels = explode('.', $domain);
        $n = count($labels);
        if ($n <= 2) {
            return $domain;
        }
        $secondLevel = ['com', 'net', 'org', 'gov', 'edu', 'co', 'ac', 'sch', 'mil', 'name', 'mobi', 'ltd', 'plc'];
        $take = (2 === strlen($labels[$n - 1]) && in_array($labels[$n - 2], $secondLevel, true)) ? 3 : 2;

        return implode('.', array_slice($labels, -$take));
    }
}
