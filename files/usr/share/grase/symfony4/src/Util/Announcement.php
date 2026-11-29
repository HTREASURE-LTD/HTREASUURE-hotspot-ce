<?php

namespace App\Util;

/**
 * A short message or offer shown on the captive portal's login page
 * (Settings > Announcement), optionally only between two dates (inclusive,
 * server time). Saved as one setting.
 */
final class Announcement
{
    public const MAX_LENGTH = 280;
    public const STYLES = ['offer', 'info', 'warning'];

    /**
     * @return array{enabled: bool, text: string, style: string, from: ?string, to: ?string}
     */
    public static function normalise(mixed $value): array
    {
        if (is_object($value)) {
            $value = json_decode((string) json_encode($value), true);
        }
        $value = is_array($value) ? $value : [];
        $date = static fn (mixed $d): ?string => is_string($d) && false !== \DateTimeImmutable::createFromFormat('!Y-m-d', $d)
            && \DateTimeImmutable::createFromFormat('!Y-m-d', $d)->format('Y-m-d') === $d ? $d : null;

        return [
            'enabled' => (bool) ($value['enabled'] ?? false),
            'text'    => mb_substr(trim((string) ($value['text'] ?? '')), 0, self::MAX_LENGTH),
            'style'   => in_array($value['style'] ?? null, self::STYLES, true) ? $value['style'] : 'offer',
            'from'    => $date($value['from'] ?? null),
            'to'      => $date($value['to'] ?? null),
        ];
    }

    /**
     * off, empty, scheduled (starts later), ended, or live
     */
    public static function state(array $a, ?\DateTimeImmutable $today = null): string
    {
        $day = ($today ?? new \DateTimeImmutable('today'))->format('Y-m-d');
        if (!$a['enabled']) {
            return 'off';
        }
        if ('' === $a['text']) {
            return 'empty';
        }
        if (null !== $a['from'] && $day < $a['from']) {
            return 'scheduled';
        }
        if (null !== $a['to'] && $day > $a['to']) {
            return 'ended';
        }

        return 'live';
    }

    /**
     * What the portal shows today, or null
     *
     * @return array{text: string, style: string}|null
     */
    public static function current(array $a, ?\DateTimeImmutable $today = null): ?array
    {
        return 'live' === self::state($a, $today) ? ['text' => $a['text'], 'style' => $a['style']] : null;
    }
}
