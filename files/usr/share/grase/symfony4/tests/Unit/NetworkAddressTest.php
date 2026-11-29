<?php

namespace App\Tests\Unit;

use App\Util\GraseUtil;
use App\Util\SystemInformation;
use PHPUnit\Framework\TestCase;

class NetworkAddressTest extends TestCase
{
    public function testIpv4AddressIsParsed(): void
    {
        self::assertSame(
            ['192.168.0.169', '255.255.255.0'],
            SystemInformation::parseIpv4Brief('wlp1s0           UP             192.168.0.169/24 fe80::9248:9aff:fe20:9055/64')
        );
    }

    public function testIpv6OnlyInterfaceHasNoAddress(): void
    {
        // A hotspot Wi-Fi LAN: up, no IPv4, only a link-local IPv6 address
        self::assertNull(SystemInformation::parseIpv4Brief('wlx7cc2c60b633e  UP             fe80::7ec2:c6ff:fe0b:633e/64'));
        self::assertNull(SystemInformation::parseIpv4Brief('eth1             DOWN           '));
    }

    public function testIpv4AfterIpv6IsFound(): void
    {
        self::assertSame(
            ['10.0.0.5', '255.255.0.0'],
            SystemInformation::parseIpv4Brief('eth0 UP fe80::1/64 10.0.0.5/16')
        );
    }

    public function testInvalidPrefixesAreSkipped(): void
    {
        self::assertNull(SystemInformation::parseIpv4Brief('eth0 UP 10.0.0.5/40'));
        self::assertNull(SystemInformation::parseIpv4Brief('eth0 UP 300.0.0.5/24'));
    }

    public function testCidrToMask(): void
    {
        self::assertSame('255.255.255.0', GraseUtil::CIDRtoMask(24));
        self::assertSame('255.255.255.255', GraseUtil::CIDRtoMask('32'));
        self::assertSame('128.0.0.0', GraseUtil::CIDRtoMask(1));
    }

    public function testCidrOutOfRangeThrowsInsteadOfShiftError(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        GraseUtil::CIDRtoMask(64);
    }
}
