<?php

namespace App\Service;

use Symfony\Component\PasswordHasher\Exception\InvalidPasswordException;
use Symfony\Component\PasswordHasher\PasswordHasherInterface;

/**
 * Verifies legacy GRASE "sha1salt" password hashes (9-char salt + sha1(salt . password)).
 *
 * It is only used as a "migrate_from" hasher: once a user logs in successfully
 * their password is re-hashed with the modern "auto" algorithm. It refuses to
 * create new hashes.
 */
final class Sha1Salted implements PasswordHasherInterface
{
    private const SALT_LENGTH = 9;

    public function hash(#[\SensitiveParameter] string $plainPassword): string
    {
        throw new InvalidPasswordException('Legacy sha1salt hashes must not be created.');
    }

    public function verify(string $hashedPassword, #[\SensitiveParameter] string $plainPassword): bool
    {
        if (\strlen($hashedPassword) !== self::SALT_LENGTH + 40 || '' === $plainPassword) {
            return false;
        }
        $salt = substr($hashedPassword, 0, self::SALT_LENGTH);

        return hash_equals($hashedPassword, $salt . sha1($salt . $plainPassword));
    }

    public function needsRehash(string $hashedPassword): bool
    {
        return true;
    }
}
