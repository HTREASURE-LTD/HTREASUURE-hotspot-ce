<?php

namespace App\Util;

use App\Entity\Setting;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * Wi-Fi opening hours: outside them FreeRADIUS refuses logins ("You are not
 * allowed to log in at this time"), and a session that starts before closing
 * time ends at closing time (logintime module caps Session-Timeout).
 *
 * Saved in Setting::OPENING_HOURS and written to every group as the
 * radgroupcheck item Login-Time (FreeRADIUS syntax, server local time).
 */
class OpeningHours
{
    public const ATTR = 'Login-Time';
    public const DAYS = ['mo' => 'Mo', 'tu' => 'Tu', 'we' => 'We', 'th' => 'Th', 'fr' => 'Fr', 'sa' => 'Sa', 'su' => 'Su'];

    public function __construct(
        private readonly SettingsUtils $settings,
        private readonly EntityManagerInterface $em,
        private readonly Connection $db,
        private readonly LoggerInterface $auditLogger,
    ) {
    }

    /**
     * @return array{enabled: bool, days: array<string, array{open: bool, from: string, to: string}>}
     */
    public static function defaults(): array
    {
        $days = [];
        foreach (array_keys(self::DAYS) as $day) {
            $days[$day] = ['open' => true, 'from' => '08:00', 'to' => '22:00'];
        }

        return ['enabled' => false, 'days' => $days];
    }

    /**
     * @return array{enabled: bool, days: array<string, array{open: bool, from: string, to: string}>}
     */
    public static function normalise(mixed $value): array
    {
        $hours = self::defaults();
        if (is_object($value)) {
            // Setting::getValue() decodes JSON to objects
            $value = json_decode((string) json_encode($value), true);
        }
        if (!is_array($value)) {
            return $hours;
        }
        $hours['enabled'] = (bool) ($value['enabled'] ?? false);
        foreach (array_keys(self::DAYS) as $day) {
            $d = $value['days'][$day] ?? null;
            if (is_array($d)) {
                $hours['days'][$day] = [
                    'open' => (bool) ($d['open'] ?? false),
                    'from' => self::validTime($d['from'] ?? '') ?? '08:00',
                    'to'   => self::validTime($d['to'] ?? '') ?? '22:00',
                ];
            }
        }

        return $hours;
    }

    public static function validTime(mixed $time): ?string
    {
        return is_string($time) && 1 === preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time) ? $time : null;
    }

    /**
     * FreeRADIUS Login-Time for these hours, or null when there is no restriction.
     * A day that closes after midnight ("22:00" to "02:00") continues on the next day.
     */
    public static function loginTime(array $hours): ?string
    {
        if (!$hours['enabled']) {
            return null;
        }
        $keys = array_keys(self::DAYS);
        $parts = [];
        foreach ($keys as $i => $day) {
            $d = $hours['days'][$day];
            if (!$d['open']) {
                continue;
            }
            $from = str_replace(':', '', $d['from']);
            $to = str_replace(':', '', $d['to']);
            $code = self::DAYS[$day];
            if ($to === $from) {
                $parts[] = $code . '0000-2400';            // open all day
            } elseif ($to > $from) {
                $parts[] = "$code$from-$to";
            } else {
                $parts[] = "$code$from-2400";             // past midnight: until the end of the day...
                if ('0000' !== $to) {
                    $parts[] = self::DAYS[$keys[($i + 1) % 7]] . "0000-$to"; // ...and on into the next
                }
            }
        }
        if ([] === $parts) {
            return null;
        }

        return implode(',', $parts);
    }

    /**
     * @return array{enabled: bool, days: array<string, array{open: bool, from: string, to: string}>}
     */
    public function get(): array
    {
        return self::normalise($this->settings->getSettingValue(Setting::OPENING_HOURS));
    }

    public function save(array $hours, ?string $by = null): void
    {
        $hours = self::normalise($hours);
        $this->settings->setSettingValue(Setting::OPENING_HOURS, $hours);
        $this->em->flush();
        $this->sync($hours);
        $this->auditLogger->info('opening_hours.saved_audit', ['rule' => self::loginTime($hours) ?? 'always open', 'by' => (string) $by]);
    }

    /**
     * Write Login-Time to every group (or remove it)
     */
    public function sync(?array $hours = null): void
    {
        $rule = self::loginTime($hours ?? $this->get());
        $this->db->transactional(static function (Connection $db) use ($rule): void {
            $db->executeStatement('DELETE FROM radgroupcheck WHERE Attribute = ?', [self::ATTR]);
            if (null === $rule) {
                return;
            }
            foreach ($db->fetchFirstColumn('SELECT id FROM `groups`') as $id) {
                $db->insert('radgroupcheck', ['GroupName' => (string) $id, 'Attribute' => self::ATTR, 'op' => ':=', 'Value' => $rule]);
            }
        });
    }

    /**
     * The server's time zone, as FreeRADIUS sees it (the system's, which PHP
     * does not follow unless php.ini says so)
     */
    public static function serverZone(): \DateTimeZone
    {
        $name = @file_get_contents('/etc/timezone');
        if (false === $name || '' === trim($name)) {
            $link = @readlink('/etc/localtime');
            $name = false !== $link && false !== ($p = strpos($link, 'zoneinfo/')) ? substr($link, $p + 9) : '';
        }
        try {
            return new \DateTimeZone('' !== trim($name) ? trim($name) : date_default_timezone_get());
        } catch (\Exception) {
            return new \DateTimeZone(date_default_timezone_get());
        }
    }

    public static function serverNow(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('now', self::serverZone());
    }

    /**
     * Today's hours for customers ("08:00–22:00"), "closed", or null when always open
     */
    public static function todayOf(array $hours, ?\DateTimeImmutable $now = null): ?string
    {
        if (!$hours['enabled']) {
            return null;
        }
        $day = strtolower(substr(($now ?? self::serverNow())->format('D'), 0, 2));
        $d = $hours['days'][$day] ?? null;
        if (null === $d || !$d['open']) {
            return 'closed';
        }

        return $d['from'] === $d['to'] ? '00:00–24:00' : $d['from'] . '–' . $d['to'];
    }

    public function today(?\DateTimeImmutable $now = null): ?string
    {
        return self::todayOf($this->get(), $now);
    }
}
