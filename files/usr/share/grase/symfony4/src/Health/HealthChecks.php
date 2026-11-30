<?php

namespace App\Health;

use App\Entity\Setting;
use App\Util\SettingsUtils;
use Doctrine\DBAL\Connection;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

/**
 * System health for admins: services, disk space, the nightly backup and
 * payments. Each check gives a level (ok, warning, danger), a translation key
 * and its parameters. Results are cached for a minute (the banner runs them on
 * every admin page).
 */
class HealthChecks
{
    public const OK = 'ok';
    public const WARNING = 'warning';
    public const DANGER = 'danger';

    public const SERVICES = ['ht-hotspot-chilli' => 'CoovaChilli', 'freeradius' => 'FreeRADIUS', 'mariadb' => 'MariaDB'];
    public const BACKUP_STATUS_FILE = '/var/lib/ht-hotspot-ce/backup-status.json';

    /** Test hooks */
    public static ?string $backupStatusFile = null;
    /** @var array<string, string>|null unit => systemctl is-active output */
    public static ?array $serviceStates = null;
    /** @var array{free: float, total: float}|null */
    public static ?array $disk = null;

    public function __construct(
        private readonly Connection $db,
        private readonly SettingsUtils $settings,
        private readonly CacheInterface $cache,
    ) {
    }

    /**
     * @return list<array{check: string, level: string, key: string, params: array}>
     */
    public function run(bool $useCache = true): array
    {
        if (!$useCache || null !== self::$backupStatusFile || null !== self::$serviceStates || null !== self::$disk) {
            return $this->collect();
        }

        return $this->cache->get('ht_health_checks', function (ItemInterface $item): array {
            $item->expiresAfter(60);

            return $this->collect();
        });
    }

    /** Only the checks that need attention */
    public function problems(bool $useCache = true): array
    {
        $problems = array_values(array_filter($this->run($useCache), static fn (array $c) => self::OK !== $c['level']));
        // Most serious first: the banner shows the first one
        usort($problems, static fn (array $a, array $b) => (self::DANGER === $b['level']) <=> (self::DANGER === $a['level']));

        return $problems;
    }

    private function collect(): array
    {
        return array_merge($this->services(), [$this->disk(), $this->backup()], $this->payments());
    }

    private function services(): array
    {
        $checks = [];
        foreach (self::SERVICES as $unit => $name) {
            $state = $this->serviceState($unit);
            if (null === $state) {
                continue; // no systemd here (container without it, tests): nothing to report
            }
            $checks[] = 'active' === $state
                ? ['check' => "service:$unit", 'level' => self::OK, 'key' => 'health.service.ok', 'params' => ['service' => $name]]
                : ['check' => "service:$unit", 'level' => self::DANGER, 'key' => 'health.service.down', 'params' => ['service' => $name, 'state' => $state, 'unit' => $unit]];
        }

        return $checks;
    }

    private function serviceState(string $unit): ?string
    {
        if (null !== self::$serviceStates) {
            return self::$serviceStates[$unit] ?? null;
        }
        if (!is_executable('/usr/bin/systemctl') || !is_dir('/run/systemd/system')) {
            return null;
        }
        $state = trim((string) shell_exec('/usr/bin/systemctl is-active ' . escapeshellarg($unit) . ' 2>/dev/null'));

        return '' === $state ? 'unknown' : $state;
    }

    private function disk(): array
    {
        $free = self::$disk['free'] ?? @disk_free_space('/var');
        $total = self::$disk['total'] ?? @disk_total_space('/var');
        if (!$free || !$total) {
            return ['check' => 'disk', 'level' => self::OK, 'key' => 'health.disk.unknown', 'params' => []];
        }
        $percent = (int) round($free / $total * 100);
        $gib = round($free / 1073741824, 1);
        // The percentage only matters when little space is left in absolute terms
        // (3% of a 1 TB disk is still plenty for a hotspot)
        $gibFree = $free / 1073741824;
        $level = match (true) {
            $gibFree < 1 || ($percent < 3 && $gibFree < 5) => self::DANGER,
            $gibFree < 2 || ($percent < 10 && $gibFree < 10) => self::WARNING,
            default => self::OK,
        };

        return ['check' => 'disk', 'level' => $level, 'key' => self::OK === $level ? 'health.disk.ok' : 'health.disk.low',
            'params' => ['free' => $gib, 'percent' => $percent]];
    }

    private function backup(): array
    {
        $file = self::$backupStatusFile ?? self::BACKUP_STATUS_FILE;
        $dir = dirname($file);
        if (is_dir($dir) && !is_executable($dir)) {
            // The backups may be fine: the web server just cannot look in the folder
            return ['check' => 'backup', 'level' => self::WARNING, 'key' => 'health.backup.unreadable', 'params' => ['dir' => $dir]];
        }
        if (file_exists($file) && !is_readable($file)) {
            return ['check' => 'backup', 'level' => self::WARNING, 'key' => 'health.backup.unreadable', 'params' => ['dir' => $file]];
        }
        $status = is_readable($file) ? json_decode((string) file_get_contents($file), true) : null;
        if (!is_array($status) || !isset($status['time'])) {
            return ['check' => 'backup', 'level' => self::WARNING, 'key' => 'health.backup.none', 'params' => []];
        }
        $time = strtotime((string) $status['time']) ?: 0;
        $hours = (int) floor((time() - $time) / 3600);
        $when = date('j M Y, H:i', $time);
        if (true !== ($status['ok'] ?? false)) {
            return ['check' => 'backup', 'level' => self::DANGER, 'key' => 'health.backup.failed',
                'params' => ['when' => $when, 'message' => mb_substr((string) ($status['message'] ?? ''), 0, 200)]];
        }
        if ($hours > 36) {
            return ['check' => 'backup', 'level' => self::WARNING, 'key' => 'health.backup.old', 'params' => ['when' => $when, 'hours' => $hours]];
        }

        return ['check' => 'backup', 'level' => self::OK, 'key' => 'health.backup.ok', 'params' => ['when' => $when]];
    }

    private function payments(): array
    {
        if (!$this->settings->getSettingValue(Setting::PAYMENTS_ENABLED)) {
            return [];
        }
        try {
            $row = $this->db->fetchAssociative(
                "SELECT SUM(status = 'paid' AND paid_at >= NOW() - INTERVAL 1 DAY) AS paid,
                        SUM(status = 'failed' AND created_at >= NOW() - INTERVAL 1 DAY) AS failed,
                        SUM(status = 'pending' AND created_at < NOW() - INTERVAL 2 HOUR AND created_at >= NOW() - INTERVAL 2 DAY) AS stuck
                 FROM payment"
            );
        } catch (\Throwable) {
            return [];
        }
        $paid = (int) $row['paid'];
        $failed = (int) $row['failed'];
        $stuck = (int) $row['stuck'];
        $checks = [];
        if ($failed >= 3 && 0 === $paid) {
            $checks[] = ['check' => 'payments', 'level' => self::DANGER, 'key' => 'health.payments.failing', 'params' => ['failed' => $failed]];
        } else {
            $checks[] = ['check' => 'payments', 'level' => self::OK, 'key' => 'health.payments.ok', 'params' => ['paid' => $paid]];
        }
        if ($stuck > 0) {
            $checks[] = ['check' => 'payments:pending', 'level' => self::WARNING, 'key' => 'health.payments.stuck', 'params' => ['count' => $stuck]];
        }

        return $checks;
    }
}
