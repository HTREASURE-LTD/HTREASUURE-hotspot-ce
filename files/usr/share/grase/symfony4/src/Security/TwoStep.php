<?php

namespace App\Security;

use App\Entity\Setting;
use App\Util\SettingsUtils;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Two-step login for staff accounts: after the password, a 6-digit code from an
 * authenticator app (or a one-time recovery code).
 *
 * Secrets are stored encrypted (libsodium secretbox, key derived from the app
 * secret in .env.local); recovery codes only as password hashes.
 */
class TwoStep
{
    public const ISSUER = 'HT Hotspot CE';
    public const RECOVERY_CODES = 8;

    /** Test hook: the clock used for codes */
    public static ?int $now = null;

    public function __construct(
        private readonly Connection $db,
        private readonly SettingsUtils $settings,
        private readonly EntityManagerInterface $em,
        private readonly LoggerInterface $auditLogger,
        #[Autowire('%kernel.secret%')] private readonly string $appSecret,
    ) {
    }

    private function time(): int
    {
        return self::$now ?? time();
    }

    public function isEnabled(string $username): bool
    {
        return false !== $this->db->fetchOne('SELECT 1 FROM staff_two_step WHERE username = ?', [$username]);
    }

    /**
     * @return array<string, string> username => enabled_at
     */
    public function enabledAccounts(): array
    {
        return $this->db->fetchAllKeyValue('SELECT username, enabled_at FROM staff_two_step');
    }

    public function isRequired(): bool
    {
        return (bool) $this->settings->getSettingValue(Setting::TWO_STEP_REQUIRED);
    }

    public function setRequired(bool $required): void
    {
        $this->settings->setSettingValue(Setting::TWO_STEP_REQUIRED, $required);
        $this->em->flush();
    }

    private function key(): string
    {
        return sodium_crypto_generichash('ht-hotspot-ce two-step ' . $this->appSecret, '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES);
    }

    private function encrypt(string $secret): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

        return base64_encode($nonce . sodium_crypto_secretbox($secret, $nonce, $this->key()));
    }

    private function decrypt(string $stored): ?string
    {
        $raw = base64_decode($stored, true);
        if (false === $raw || strlen($raw) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
            return null;
        }
        $plain = sodium_crypto_secretbox_open(
            substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            $this->key()
        );

        return false === $plain ? null : $plain;
    }

    /**
     * Turn two-step login on with a new secret, once the person has shown a valid
     * code from it. Returns the recovery codes (shown once), or null for a wrong code.
     *
     * @return string[]|null
     */
    public function enable(string $username, string $secret, string $code): ?array
    {
        $step = Totp::verify($secret, $code, $this->time());
        if (null === $step) {
            return null;
        }
        $codes = [];
        for ($i = 0; $i < self::RECOVERY_CODES; $i++) {
            $codes[] = implode('-', str_split(strtolower(substr(Totp::base32Encode(random_bytes(10)), 0, 10)), 5));
        }
        $this->db->executeStatement('DELETE FROM staff_two_step WHERE username = ?', [$username]);
        $this->db->insert('staff_two_step', [
            'username'       => $username,
            'secret'         => $this->encrypt($secret),
            'last_step'      => $step,
            'recovery_codes' => json_encode(array_map(static fn (string $c) => password_hash($c, PASSWORD_DEFAULT), $codes)),
            'enabled_at'     => date('Y-m-d H:i:s'),
        ]);
        $this->auditLogger->info('two_step.enabled_audit', ['username' => $username]);

        return $codes;
    }

    public function disable(string $username, ?string $by = null): void
    {
        if ($this->db->executeStatement('DELETE FROM staff_two_step WHERE username = ?', [$username]) > 0) {
            $this->auditLogger->info($by && $by !== $username ? 'two_step.reset_audit' : 'two_step.disabled_audit', ['username' => $username, 'by' => $by ?? $username]);
        }
    }

    /**
     * Check a code at login: an authenticator code (each works once) or an unused
     * recovery code (then crossed off)
     *
     * @return 'code'|'recovery'|null
     */
    public function verify(string $username, string $input): ?string
    {
        $row = $this->db->fetchAssociative('SELECT secret, last_step, recovery_codes FROM staff_two_step WHERE username = ?', [$username]);
        if (false === $row) {
            return null;
        }
        $secret = $this->decrypt((string) $row['secret']);
        if (null !== $secret) {
            $step = Totp::verify($secret, $input, $this->time(), null === $row['last_step'] ? null : (int) $row['last_step']);
            if (null !== $step) {
                // Only move forward: a concurrent login with the same code loses
                $updated = $this->db->executeStatement(
                    'UPDATE staff_two_step SET last_step = ? WHERE username = ? AND (last_step IS NULL OR last_step < ?)',
                    [$step, $username, $step]
                );

                return $updated > 0 ? 'code' : null;
            }
        }
        $candidate = strtolower(preg_replace('/[^a-z0-9]/i', '', $input) ?? '');
        if (10 !== strlen($candidate)) {
            return null;
        }
        $candidate = substr($candidate, 0, 5) . '-' . substr($candidate, 5);
        $hashes = json_decode((string) $row['recovery_codes'], true) ?: [];
        foreach ($hashes as $i => $hash) {
            if (password_verify($candidate, $hash)) {
                unset($hashes[$i]);
                $this->db->update('staff_two_step', ['recovery_codes' => json_encode(array_values($hashes))], ['username' => $username]);
                $this->auditLogger->info('two_step.recovery_used_audit', ['username' => $username, 'left' => count($hashes)]);

                return 'recovery';
            }
        }

        return null;
    }

    public function recoveryCodesLeft(string $username): int
    {
        $json = $this->db->fetchOne('SELECT recovery_codes FROM staff_two_step WHERE username = ?', [$username]);

        return false === $json ? 0 : count(json_decode((string) $json, true) ?: []);
    }
}
