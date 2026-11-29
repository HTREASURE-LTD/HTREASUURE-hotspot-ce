<?php

namespace App\Tests\Unit;

use App\Util\Announcement;
use PHPUnit\Framework\TestCase;

class AnnouncementTest extends TestCase
{
    public function testStates(): void
    {
        $today = new \DateTimeImmutable('2026-12-05');
        $a = Announcement::normalise(['enabled' => true, 'text' => ' Weekend offer ', 'style' => 'info', 'from' => '2026-12-05', 'to' => '2026-12-06']);
        self::assertSame('Weekend offer', $a['text']);
        self::assertSame('live', Announcement::state($a, $today));
        self::assertSame(['text' => 'Weekend offer', 'style' => 'info'], Announcement::current($a, $today));
        self::assertSame('live', Announcement::state($a, $today->modify('+1 day')), 'the last day is included');
        self::assertSame('ended', Announcement::state($a, $today->modify('+2 days')));
        self::assertSame('scheduled', Announcement::state($a, $today->modify('-1 day')));
        self::assertNull(Announcement::current($a, $today->modify('-1 day')));

        self::assertSame('off', Announcement::state(['enabled' => false] + $a, $today));
        self::assertSame('empty', Announcement::state(['text' => ''] + $a, $today));
        self::assertSame('live', Announcement::state(['from' => null, 'to' => null] + $a, $today));
    }

    public function testNormaliseCleansUp(): void
    {
        $a = Announcement::normalise(['enabled' => 1, 'text' => str_repeat('x', 400), 'style' => 'flashing', 'from' => '2026-02-31', 'to' => 'soon']);
        self::assertSame(Announcement::MAX_LENGTH, mb_strlen($a['text']));
        self::assertSame('offer', $a['style']);
        self::assertNull($a['from']);
        self::assertNull($a['to']);
        self::assertSame(['enabled' => false, 'text' => '', 'style' => 'offer', 'from' => null, 'to' => null], Announcement::normalise(null));
    }
}
