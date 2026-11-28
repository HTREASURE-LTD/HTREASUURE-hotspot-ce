<?php

namespace App\Tests\Unit;

use App\Twig\GraseExtension;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class GraseExtensionTest extends TestCase
{
    public static function bytesProvider(): iterable
    {
        yield [null, ''];
        yield [0, '0 B'];
        yield [512, '512 B'];
        yield [1536, '1.50 KiB'];
        yield [1073741824, '1.00 GiB'];
        yield ['2097152', '2.00 MiB'];
    }

    #[DataProvider('bytesProvider')]
    public function testFormatBytes(int|string|null $input, string $expected): void
    {
        self::assertSame($expected, GraseExtension::formatBytes($input));
    }

    public function testTruncate(): void
    {
        self::assertSame('short', GraseExtension::truncate('short', 10));
        self::assertSame('abcde...', GraseExtension::truncate('abcdefghij', 5));
        self::assertSame('ñññ...', GraseExtension::truncate('ññññññ', 3));
        self::assertSame('', GraseExtension::truncate(null));
    }

    public function testFormatKbps(): void
    {
        self::assertSame('', GraseExtension::formatKbps(null));
        self::assertSame('', GraseExtension::formatKbps(0));
        self::assertSame('512 kbps', GraseExtension::formatKbps(512));
        self::assertSame('1 Mbps', GraseExtension::formatKbps(1000));
        self::assertSame('2.5 Mbps', GraseExtension::formatKbps(2500));
        self::assertSame('1.5 Gbps', GraseExtension::formatKbps(1500000));
    }
}
