<?php

namespace App\Tests\Unit;

use App\Network\WalledGarden;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class WalledGardenNormaliseTest extends TestCase
{
    #[DataProvider('entries')]
    public function testNormalise(string $input, ?string $expected): void
    {
        self::assertSame($expected, WalledGarden::normalise($input));
    }

    public static function entries(): array
    {
        return [
            'domain'             => ['example.com', 'example.com'],
            'upper case, spaces' => ['  Example.COM ', 'example.com'],
            'link with path'     => ['https://www.example.com.ng/menu?x=1', 'www.example.com.ng'],
            'port'               => ['http://example.com:8080/', 'example.com'],
            'wildcard'           => ['*.example.com', 'example.com'],
            'leading dot'        => ['.example.com', 'example.com'],
            'trailing dot'       => ['example.com.', 'example.com'],
            'ipv4'               => ['192.0.2.10', '192.0.2.10'],
            'cidr'               => ['192.0.2.0/24', '192.0.2.0/24'],
            'cidr too wide'      => ['10.0.0.0/4', null],
            'bad ipv4'           => ['300.1.1.1', null],
            'no tld'             => ['localhost', null],
            'space inside'       => ['exa mple.com', null],
            'quote injection'    => ['evil.com"; touch /tmp/x', null],
            'newline injection'  => ["evil.com\nuamallowed 0.0.0.0/0", null],
            'leading hyphen'     => ['-x.com', null],
            'empty'              => ['', null],
            'ipv6'               => ['2001:db8::1', null],
        ];
    }
}
