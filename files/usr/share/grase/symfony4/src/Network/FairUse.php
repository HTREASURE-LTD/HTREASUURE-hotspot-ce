<?php

namespace App\Network;

use App\Entity\Setting;
use App\Util\SettingsUtils;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * Fair use (Settings > Fair use): a customer who uses more than the allowance in
 * an hour is slowed for a while, so one heavy user cannot fill the line. Either
 * always, or only while the internet line is busy.
 *
 * Run once a minute (grase:fair-use:run). Each run samples every logged-in
 * session's data use, slows sessions over the allowance, and puts back the
 * plan's speed when the slow period ends (or the rule is switched off).
 */
class FairUse
{
    public const WINDOW_MINUTES = 60;

    /**
     * Test hook: replaces reading the WAN interface's byte counters
     *
     * @var null|callable(string): ?int
     */
    public static $wanBytes = null;

    public function __construct(
        private readonly Connection $db,
        private readonly SettingsUtils $settings,
        private readonly EntityManagerInterface $em,
        private readonly ChilliControl $chilli,
        private readonly LoggerInterface $auditLogger,
    ) {
    }

    /**
     * @return array{enabled: bool, mb_per_hour: int, slow_down_kbps: int, slow_up_kbps: int, slow_minutes: int,
     *   when: string, line_mbps: int, busy_percent: int}
     */
    public static function defaults(): array
    {
        return ['enabled' => false, 'mb_per_hour' => 500, 'slow_down_kbps' => 512, 'slow_up_kbps' => 256,
            'slow_minutes' => 30, 'when' => 'always', 'line_mbps' => 20, 'busy_percent' => 80];
    }

    public static function normalise(mixed $value): array
    {
        if (is_object($value)) {
            $value = json_decode((string) json_encode($value), true);
        }
        $c = self::defaults();
        if (!is_array($value)) {
            return $c;
        }
        $int = static fn (string $k, int $min, int $max) => isset($value[$k]) && is_numeric($value[$k])
            ? max($min, min($max, (int) $value[$k])) : $c[$k];

        return [
            'enabled'        => (bool) ($value['enabled'] ?? false),
            'mb_per_hour'    => $int('mb_per_hour', 10, 100000),
            'slow_down_kbps' => $int('slow_down_kbps', 64, 100000),
            'slow_up_kbps'   => $int('slow_up_kbps', 32, 100000),
            'slow_minutes'   => $int('slow_minutes', 5, 1440),
            'when'           => in_array($value['when'] ?? null, ['always', 'busy'], true) ? $value['when'] : 'always',
            'line_mbps'      => $int('line_mbps', 1, 10000),
            'busy_percent'   => $int('busy_percent', 10, 100),
        ];
    }

    public function config(): array
    {
        return self::normalise($this->settings->getSettingValue(Setting::FAIR_USE));
    }

    public function save(array $config): void
    {
        $this->settings->setSettingValue(Setting::FAIR_USE, self::normalise($config));
        $this->em->flush();
    }

    /**
     * One run (every minute)
     *
     * @return array{sessions: int, slowed: int, restored: int, busy: ?bool}|null null when CoovaChilli could not be asked
     */
    public function run(?\DateTimeImmutable $now = null): ?array
    {
        $now ??= new \DateTimeImmutable();
        $config = $this->config();
        $sessions = $this->chilli->sessions();
        if (null === $sessions) {
            return null;
        }
        $bySession = array_column($sessions, null, 'sessionId');
        $stats = ['sessions' => count($sessions), 'slowed' => 0, 'restored' => 0, 'busy' => null];

        // Samples: this session's total bytes now; old ones are no longer needed
        foreach ($sessions as $s) {
            $this->db->executeStatement(
                'INSERT INTO fair_use_sample (session_id, sampled_at, bytes) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE bytes = VALUES(bytes)',
                [$s['sessionId'], $now->format('Y-m-d H:i:00'), $s['bytes']]
            );
        }
        $this->db->executeStatement('DELETE FROM fair_use_sample WHERE sampled_at < ?', [$now->modify('-2 hours')->format('Y-m-d H:i:s')]);

        // Slowed sessions: put the speed back when the time is up, the rule is off, or the session ended
        foreach ($this->active() as $event) {
            $session = $bySession[$event['session_id']] ?? null;
            if (null === $session) {
                $this->finish((int) $event['id'], 'ended', $now);
                continue;
            }
            if (!$config['enabled'] || $now >= new \DateTimeImmutable($event['ends_at'])) {
                if ($this->restore($session)) {
                    $this->finish((int) $event['id'], $config['enabled'] ? 'time_up' : 'switched_off', $now);
                    $stats['restored']++;
                }
            }
        }
        if (!$config['enabled']) {
            return $stats;
        }

        if ('busy' === $config['when']) {
            $stats['busy'] = $this->lineBusy($config, $now);
            if (!$stats['busy']) {
                return $stats;
            }
        }

        $slowedIds = array_column($this->active(), 'session_id');
        $limit = $config['mb_per_hour'] * 1048576;
        foreach ($sessions as $s) {
            if (in_array($s['sessionId'], $slowedIds, true)) {
                continue;
            }
            $used = $this->usedInWindow($s, $now);
            if ($used <= $limit) {
                continue;
            }
            if ($this->chilli->setBandwidth($s, $config['slow_down_kbps'] * 1000, $config['slow_up_kbps'] * 1000)) {
                $this->db->insert('fair_use_event', [
                    'username'   => $s['username'],
                    'mac'        => preg_match('/^([0-9A-F]{2}-){5}[0-9A-F]{2}$/', $s['mac']) ? $s['mac'] : null,
                    'ip'         => $s['ip'],
                    'session_id' => $s['sessionId'],
                    'used_bytes' => $used,
                    'started_at' => $now->format('Y-m-d H:i:s'),
                    'ends_at'    => $now->modify('+' . $config['slow_minutes'] . ' minutes')->format('Y-m-d H:i:s'),
                ]);
                $this->auditLogger->info('fair_use.slowed_audit', ['username' => $s['username'], 'mb' => (int) round($used / 1048576)]);
                $stats['slowed']++;
            }
        }

        return $stats;
    }

    /**
     * Bytes the session used in the last hour; or since it started, or since its
     * last slowdown ended, if later (a fresh allowance after being slowed)
     */
    private function usedInWindow(array $session, \DateTimeImmutable $now): int
    {
        $from = $now->modify('-' . self::WINDOW_MINUTES . ' minutes')->format('Y-m-d H:i:s');
        $restored = $this->db->fetchOne(
            'SELECT MAX(restored_at) FROM fair_use_event WHERE session_id = ? AND restored_at IS NOT NULL',
            [$session['sessionId']]
        );
        if (is_string($restored) && $restored > $from) {
            $from = $restored;
        }
        // No sample before $from: the session started inside the window, so it counts from 0
        $hasOlder = (bool) $this->db->fetchOne('SELECT 1 FROM fair_use_sample WHERE session_id = ? AND sampled_at < ? LIMIT 1', [$session['sessionId'], $from]);
        $base = $hasOlder ? $this->db->fetchOne(
            'SELECT bytes FROM fair_use_sample WHERE session_id = ? AND sampled_at >= ? ORDER BY sampled_at ASC LIMIT 1',
            [$session['sessionId'], $from]
        ) : 0;

        return max(0, $session['bytes'] - (false === $base ? $session['bytes'] : (int) $base));
    }

    /**
     * Is the internet line busy? Compares the WAN interface's download rate since
     * the last run with the line speed the admin entered.
     */
    private function lineBusy(array $config, \DateTimeImmutable $now): bool
    {
        $wan = (string) $this->settings->getSettingValue(Setting::NETWORK_WAN_INTERFACE);
        $bytes = null !== self::$wanBytes ? (self::$wanBytes)($wan) : self::readWanBytes($wan);
        if (null === $bytes) {
            return false;
        }
        $last = $this->db->fetchAssociative("SELECT bytes, sampled_at FROM fair_use_sample WHERE session_id = '#wan' ORDER BY sampled_at DESC LIMIT 1");
        $this->db->executeStatement(
            "INSERT INTO fair_use_sample (session_id, sampled_at, bytes) VALUES ('#wan', ?, ?) ON DUPLICATE KEY UPDATE bytes = VALUES(bytes)",
            [$now->format('Y-m-d H:i:00'), $bytes]
        );
        if (false === $last) {
            return false;
        }
        $seconds = $now->getTimestamp() - (new \DateTimeImmutable($last['sampled_at']))->getTimestamp();
        if ($seconds < 30 || $bytes < (int) $last['bytes']) {
            return false;
        }
        $mbps = ($bytes - (int) $last['bytes']) * 8 / $seconds / 1e6;

        return $mbps >= $config['line_mbps'] * $config['busy_percent'] / 100;
    }

    public static function readWanBytes(string $interface): ?int
    {
        if (1 !== preg_match('/^[A-Za-z0-9_.:@-]{1,15}$/', $interface)) {
            return null;
        }
        $rx = @file_get_contents("/sys/class/net/$interface/statistics/rx_bytes");

        return false === $rx ? null : (int) trim($rx);
    }

    /** Put back the plan's speed: the voucher's own, else its group's, else no limit */
    public function restore(array $session): bool
    {
        $speed = fn (string $attr): int => (int) ($this->db->fetchOne(
            'SELECT Value FROM radreply WHERE UserName = ? AND Attribute = ? LIMIT 1',
            [$session['username'], $attr]
        ) ?: $this->db->fetchOne(
            'SELECT r.Value FROM radusergroup u JOIN radgroupreply r ON r.GroupName = u.GroupName
             WHERE u.UserName = ? AND r.Attribute = ? ORDER BY u.priority LIMIT 1',
            [$session['username'], $attr]
        ) ?: 0);

        return $this->chilli->setBandwidth($session, $speed('WISPr-Bandwidth-Max-Down'), $speed('WISPr-Bandwidth-Max-Up'));
    }

    /** Restore one slowed session now (from the admin page) */
    public function restoreNow(int $eventId): bool
    {
        $event = $this->db->fetchAssociative('SELECT * FROM fair_use_event WHERE id = ? AND restored_at IS NULL', [$eventId]);
        if (false === $event) {
            return false;
        }
        $session = array_column($this->chilli->sessions() ?? [], null, 'sessionId')[$event['session_id']] ?? null;
        if (null !== $session && !$this->restore($session)) {
            return false;
        }
        $this->finish($eventId, null === $session ? 'ended' : 'by_admin', new \DateTimeImmutable());
        $this->auditLogger->info('fair_use.restored_audit', ['username' => $event['username']]);

        return true;
    }

    private function finish(int $id, string $reason, \DateTimeImmutable $now): void
    {
        $this->db->update('fair_use_event', ['restored_at' => $now->format('Y-m-d H:i:s'), 'restore_reason' => $reason], ['id' => $id]);
    }

    /** @return list<array<string, mixed>> sessions slowed now */
    public function active(): array
    {
        return $this->db->fetchAllAssociative('SELECT * FROM fair_use_event WHERE restored_at IS NULL ORDER BY started_at');
    }

    /** @return list<array<string, mixed>> */
    public function recent(int $limit = 50): array
    {
        return $this->db->fetchAllAssociative(sprintf('SELECT * FROM fair_use_event ORDER BY started_at DESC, id DESC LIMIT %d', $limit));
    }
}
