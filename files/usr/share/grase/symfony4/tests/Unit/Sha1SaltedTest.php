<?php

namespace App\Tests\Unit;

use App\Service\Sha1Salted;
use PHPUnit\Framework\TestCase;
use Symfony\Component\PasswordHasher\Exception\InvalidPasswordException;

class Sha1SaltedTest extends TestCase
{
    private static function legacyHash(string $password, string $salt = 'abcdef123'): string
    {
        return $salt . sha1($salt . $password);
    }

    public function testVerifiesLegacyHash(): void
    {
        $hasher = new Sha1Salted();
        self::assertTrue($hasher->verify(self::legacyHash('hotspot'), 'hotspot'));
        self::assertFalse($hasher->verify(self::legacyHash('hotspot'), 'wrong'));
    }

    public function testRejectsMalformedHashesAndEmptyPasswords(): void
    {
        $hasher = new Sha1Salted();
        self::assertFalse($hasher->verify('short', 'hotspot'));
        self::assertFalse($hasher->verify(self::legacyHash(''), ''));
        self::assertFalse($hasher->verify(password_hash('x', PASSWORD_BCRYPT), 'x'));
    }

    public function testAlwaysNeedsRehash(): void
    {
        self::assertTrue((new Sha1Salted())->needsRehash(self::legacyHash('x')));
    }

    public function testRefusesToCreateLegacyHashes(): void
    {
        $this->expectException(InvalidPasswordException::class);
        (new Sha1Salted())->hash('anything');
    }
}
