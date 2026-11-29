<?php

namespace App\Tests\Unit;

use App\Security\Totp;
use PHPUnit\Framework\TestCase;

class TotpTest extends TestCase
{
    private const RFC_SECRET = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ'; // "12345678901234567890"

    public function testRfc6238Sha1Vectors(): void
    {
        foreach ([59 => '94287082', 1111111109 => '07081804', 1111111111 => '14050471', 1234567890 => '89005924', 2000000000 => '69279037'] as $time => $code) {
            self::assertSame($code, Totp::code(self::RFC_SECRET, Totp::step($time), 8), "time $time");
            self::assertSame(substr($code, 2), Totp::code(self::RFC_SECRET, Totp::step($time)));
        }
    }

    public function testBase32RoundTrip(): void
    {
        self::assertSame(self::RFC_SECRET, Totp::base32Encode('12345678901234567890'));
        self::assertSame('12345678901234567890', Totp::base32Decode(strtolower(self::RFC_SECRET)));
        $secret = Totp::generateSecret();
        self::assertMatchesRegularExpression('/^[A-Z2-7]{32}$/', $secret);
        self::assertSame(20, strlen(Totp::base32Decode($secret)));
    }

    public function testVerifyAllowsOneStepDriftAndRefusesReuse(): void
    {
        $t = 1234567890;
        $now = Totp::step($t);
        self::assertSame($now, Totp::verify(self::RFC_SECRET, Totp::code(self::RFC_SECRET, $now), $t));
        self::assertSame($now - 1, Totp::verify(self::RFC_SECRET, Totp::code(self::RFC_SECRET, $now - 1), $t));
        self::assertSame($now + 1, Totp::verify(self::RFC_SECRET, '  ' . Totp::code(self::RFC_SECRET, $now + 1), $t));
        self::assertNull(Totp::verify(self::RFC_SECRET, Totp::code(self::RFC_SECRET, $now - 2), $t));
        // Already used this step: refused
        self::assertNull(Totp::verify(self::RFC_SECRET, Totp::code(self::RFC_SECRET, $now), $t, $now));
        self::assertNull(Totp::verify(self::RFC_SECRET, 'abcdef', $t));
        self::assertNull(Totp::verify(self::RFC_SECRET, '12345', $t));
    }

    public function testUri(): void
    {
        self::assertSame(
            'otpauth://totp/HT%20Hotspot%20CE:ada%40cafe?secret=ABC&issuer=HT%20Hotspot%20CE&algorithm=SHA1&digits=6&period=30',
            Totp::uri('ABC', 'ada@cafe', 'HT Hotspot CE')
        );
    }
}
