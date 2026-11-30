<?php

namespace App\Twig;

use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;

/**
 * Small Twig filters that replace the abandoned pnz/twig-extension-number and
 * twig/extensions (TextExtension) packages.
 */
class GraseExtension extends AbstractExtension
{
    public function getFilters(): array
    {
        return [
            new TwigFilter('format_bytes', [self::class, 'formatBytes']),
            new TwigFilter('truncate', [self::class, 'truncate']),
            new TwigFilter('format_kbps', [self::class, 'formatKbps']),
            // 250000 → ₦2,500
            new TwigFilter('naira_kobo', [\App\Alert\EmailAlerts::class, 'naira']),
            // Which channels (sms, whatsapp) a voucher send got through on
            new TwigFilter('sent_channels', [\App\Sms\TermiiSms::class, 'sentChannels']),
        ];
    }

    /**
     * Human readable byte count using binary (1024) units, e.g. 1.5 MiB.
     */
    public static function formatBytes(int|float|string|null $bytes, int $precision = 2): string
    {
        if ($bytes === null || $bytes === '') {
            return '';
        }
        $bytes = max(0, (float) $bytes);
        $units = ['B', 'KiB', 'MiB', 'GiB', 'TiB', 'PiB'];
        $power = $bytes > 0 ? min((int) floor(log($bytes, 1024)), \count($units) - 1) : 0;
        $value = $bytes / (1024 ** $power);

        return ($power === 0 ? (string) (int) $value : number_format($value, $precision)) . ' ' . $units[$power];
    }

    /**
     * Line speed from kbit/s using decimal units, e.g. 512 kbps, 2 Mbps, 1.5 Gbps.
     */
    public static function formatKbps(int|float|string|null $kbps): string
    {
        if ($kbps === null || $kbps === '' || (float) $kbps <= 0) {
            return '';
        }
        $kbps = (float) $kbps;
        foreach ([[1_000_000, 'Gbps'], [1000, 'Mbps']] as [$size, $unit]) {
            if ($kbps >= $size) {
                return rtrim(rtrim(number_format($kbps / $size, 1, '.', ''), '0'), '.') . ' ' . $unit;
            }
        }

        return (int) round($kbps) . ' kbps';
    }

    /**
     * Truncate a string to $length characters (multibyte safe), appending $separator.
     */
    public static function truncate(?string $value, int $length = 30, string $separator = '...'): string
    {
        $value = (string) $value;
        if (mb_strlen($value) <= $length) {
            return $value;
        }

        return rtrim(mb_substr($value, 0, $length)) . $separator;
    }
}
