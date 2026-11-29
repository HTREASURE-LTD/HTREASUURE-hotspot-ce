<?php

namespace App\Util;

/**
 * CoovaChilli's view of the hotspot LAN (`chilli_query -json list`): which
 * device (MAC) holds which IP, and whether it is logged in and as whom. This is
 * authoritative and cannot be spoofed by a client's request.
 */
class ChilliSessions
{
    /** Test hook: when set, used instead of running chilli_query */
    public static ?array $override = null;

    /**
     * The session for a client IP, or null when CoovaChilli does not know it
     *
     * @return array{mac: string, authenticated: bool, username: ?string}|null
     */
    public function forIp(string $ip): ?array
    {
        $leases = self::$override ?? GraseUtil::getChilliLeases();
        if (!is_array($leases) || !is_array($leases['sessions'] ?? null)) {
            return null;
        }
        foreach ($leases['sessions'] as $session) {
            $mac = strtoupper((string) ($session['macAddress'] ?? ''));
            if (($session['ipAddress'] ?? null) === $ip && preg_match('/^([0-9A-F]{2}-){5}[0-9A-F]{2}$/', $mac)) {
                $username = $session['session']['userName'] ?? null;

                return [
                    'mac'           => $mac,
                    'authenticated' => 1 === (int) ($session['clientState'] ?? 0),
                    'username'      => is_string($username) && '' !== $username ? $username : null,
                ];
            }
        }

        return null;
    }
}
