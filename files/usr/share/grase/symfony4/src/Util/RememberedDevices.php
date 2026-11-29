<?php

namespace App\Util;

use App\Entity\Setting;
use Doctrine\DBAL\Connection;

/**
 * "Remember this device": a phone that logged in with a voucher reconnects on
 * its own until the voucher runs out (RADIUS then refuses it as usual) or the
 * remembered login expires. The device is identified by CoovaChilli from the
 * request's IP, never by anything the phone sends, and the voucher password
 * never goes back to the phone: the gateway computes the CHAP response.
 */
class RememberedDevices
{
    public const DAYS = 30;

    public function __construct(
        private readonly Connection $db,
        private readonly ChilliSessions $chilli,
        private readonly SettingsUtils $settings,
    ) {
    }

    public function isEnabled(): bool
    {
        $value = $this->settings->getSettingValue(Setting::PORTAL_REMEMBER_DEVICES);

        return null === $value || (bool) $value; // on unless switched off
    }

    /**
     * Remember the device at $ip for the voucher it is logged in with now
     */
    public function remember(string $ip): bool
    {
        $session = $this->chilli->forIp($ip);
        if (!$this->isEnabled() || null === $session || !$session['authenticated'] || null === $session['username']
            || false === $this->password($session['username'])) {
            return false;
        }
        $this->purge();
        $now = new \DateTimeImmutable();
        $this->db->executeStatement(
            'INSERT INTO remembered_device (mac, username, created_at, last_used_at, expires_at) VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE username = VALUES(username), created_at = VALUES(created_at),
                                     last_used_at = VALUES(last_used_at), expires_at = VALUES(expires_at)',
            [$session['mac'], $session['username'], $now->format('Y-m-d H:i:s'), $now->format('Y-m-d H:i:s'),
             $now->modify('+' . self::DAYS . ' days')->format('Y-m-d H:i:s')]
        );

        return true;
    }

    public function forget(string $ip): bool
    {
        $session = $this->chilli->forIp($ip);

        return null !== $session && $this->db->delete('remembered_device', ['mac' => $session['mac']]) > 0;
    }

    /**
     * Login for a remembered, not yet logged in device: its username and the
     * CHAP response for CoovaChilli's challenge
     *
     * @return array{username: string, response: string}|null
     */
    public function loginFor(string $ip, string $challenge): ?array
    {
        if (!$this->isEnabled() || !preg_match('/^[0-9a-fA-F]{32}$/D', $challenge)) {
            return null;
        }
        $session = $this->chilli->forIp($ip);
        if (null === $session || $session['authenticated']) {
            return null;
        }
        $username = $this->db->fetchOne(
            'SELECT username FROM remembered_device WHERE mac = ? AND expires_at > NOW()',
            [$session['mac']]
        );
        $password = false === $username ? false : $this->password((string) $username);
        if (false === $password) {
            return null;
        }
        $this->db->update('remembered_device', ['last_used_at' => date('Y-m-d H:i:s')], ['mac' => $session['mac']]);

        return [
            'username' => (string) $username,
            'response' => md5("\0" . $password . pack('H32', $challenge)),
        ];
    }

    public function isRemembered(string $ip): bool
    {
        $session = $this->chilli->forIp($ip);

        return null !== $session && false !== $this->db->fetchOne(
            'SELECT 1 FROM remembered_device WHERE mac = ? AND expires_at > NOW()',
            [$session['mac']]
        );
    }

    /** Housekeeping: drop expired entries and those whose account is gone */
    public function purge(): int
    {
        return $this->db->executeStatement(
            'DELETE FROM remembered_device WHERE expires_at <= NOW()
                OR NOT EXISTS (SELECT 1 FROM radcheck c WHERE c.UserName = remembered_device.username AND c.Attribute = \'Cleartext-Password\')'
        );
    }

    private function password(string $username): string|false
    {
        return $this->db->fetchOne(
            "SELECT Value FROM radcheck WHERE UserName = ? AND Attribute = 'Cleartext-Password' LIMIT 1",
            [$username]
        );
    }
}
