<?php

namespace App\Tests\Unit;

use App\Util\OpeningHours;
use PHPUnit\Framework\TestCase;

class OpeningHoursTest extends TestCase
{
    private static function hours(array $days, bool $enabled = true): array
    {
        $hours = OpeningHours::defaults();
        $hours['enabled'] = $enabled;
        foreach ($hours['days'] as $day => $d) {
            $hours['days'][$day] = $days[$day] ?? ['open' => false, 'from' => '08:00', 'to' => '22:00'];
        }

        return $hours;
    }

    public function testDisabledMeansNoRule(): void
    {
        self::assertNull(OpeningHours::loginTime(OpeningHours::defaults()));
        self::assertNull(OpeningHours::loginTime(self::hours([])));
    }

    public function testEveryDay(): void
    {
        $hours = OpeningHours::defaults();
        $hours['enabled'] = true;
        self::assertSame(
            'Mo0800-2200,Tu0800-2200,We0800-2200,Th0800-2200,Fr0800-2200,Sa0800-2200,Su0800-2200',
            OpeningHours::loginTime($hours)
        );
    }

    public function testClosedDaysAndAllDay(): void
    {
        $rule = OpeningHours::loginTime(self::hours([
            'mo' => ['open' => true, 'from' => '09:30', 'to' => '17:00'],
            'sa' => ['open' => true, 'from' => '00:00', 'to' => '00:00'],
        ]));
        self::assertSame('Mo0930-1700,Sa0000-2400', $rule);
    }

    public function testPastMidnightCarriesOnIntoTheNextDay(): void
    {
        self::assertSame('Fr2000-2400,Sa0000-0200', OpeningHours::loginTime(self::hours([
            'fr' => ['open' => true, 'from' => '20:00', 'to' => '02:00'],
        ])));
        // Sunday night continues on Monday
        self::assertSame('Su1800-2400,Mo0000-0100', OpeningHours::loginTime(self::hours([
            'su' => ['open' => true, 'from' => '18:00', 'to' => '01:00'],
        ])));
        // Closing at midnight is just the end of the day
        self::assertSame('Th1800-2400', OpeningHours::loginTime(self::hours([
            'th' => ['open' => true, 'from' => '18:00', 'to' => '00:00'],
        ])));
    }

    public function testNormaliseRejectsBadInput(): void
    {
        $hours = OpeningHours::normalise(['enabled' => 1, 'days' => ['mo' => ['open' => 1, 'from' => '25:00', 'to' => 'x']]]);
        self::assertTrue($hours['enabled']);
        self::assertSame(['open' => true, 'from' => '08:00', 'to' => '22:00'], $hours['days']['mo']);
        self::assertSame(OpeningHours::defaults(), OpeningHours::normalise('junk'));
        self::assertNull(OpeningHours::validTime('7:00'));
        self::assertSame('07:00', OpeningHours::validTime('07:00'));
    }

    public function testTodayOf(): void
    {
        $hours = self::hours(['fr' => ['open' => true, 'from' => '20:00', 'to' => '02:00'], 'sa' => ['open' => true, 'from' => '10:00', 'to' => '10:00']]);
        $friday = new \DateTimeImmutable('2026-11-27 12:00');
        self::assertSame('20:00–02:00', OpeningHours::todayOf($hours, $friday));
        self::assertSame('00:00–24:00', OpeningHours::todayOf($hours, $friday->modify('+1 day')));
        self::assertSame('closed', OpeningHours::todayOf($hours, $friday->modify('+2 days')));
        $hours['enabled'] = false;
        self::assertNull(OpeningHours::todayOf($hours, $friday));
    }
}
