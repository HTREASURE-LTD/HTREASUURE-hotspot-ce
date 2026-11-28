<?php

namespace App\Tests\Unit;

use App\Util\AutoCreateUser;
use PHPUnit\Framework\TestCase;

class AutoCreateUserTest extends TestCase
{
    private const LEASES = ['sessions' => [
        ['nasPort' => 1, 'clientState' => 0, 'ipAddress' => '10.1.0.2', 'macAddress' => 'F2-49-D1-9E-91-25', 'dhcpState' => 'dnat'],
        ['nasPort' => 2, 'clientState' => 1, 'ipAddress' => '10.1.0.3', 'macAddress' => 'aa-bb-cc-dd-ee-ff', 'dhcpState' => 'pass'],
        ['nasPort' => 3, 'clientState' => 0, 'ipAddress' => '10.1.0.4', 'macAddress' => 'not-a-mac', 'dhcpState' => 'dnat'],
    ]];

    public function testFindsMacForIp(): void
    {
        self::assertSame('F2-49-D1-9E-91-25', AutoCreateUser::macFromChilliLeases(self::LEASES, '10.1.0.2'));
        self::assertSame('AA-BB-CC-DD-EE-FF', AutoCreateUser::macFromChilliLeases(self::LEASES, '10.1.0.3'));
    }

    public function testUnknownIpOrBadDataGivesNull(): void
    {
        self::assertNull(AutoCreateUser::macFromChilliLeases(self::LEASES, '10.1.0.99'));
        self::assertNull(AutoCreateUser::macFromChilliLeases(self::LEASES, '10.1.0.4'));
        self::assertNull(AutoCreateUser::macFromChilliLeases(false, '10.1.0.2'));
        self::assertNull(AutoCreateUser::macFromChilliLeases(['sessions' => 'x'], '10.1.0.2'));
    }

    public function testAutoUsernameIsReversibleMac(): void
    {
        self::assertSame('5219e91d942f', (new AutoCreateUser())->macToAutoUsername('F2-49-D1-9E-91-25'));
    }
}
