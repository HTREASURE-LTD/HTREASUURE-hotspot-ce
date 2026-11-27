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
