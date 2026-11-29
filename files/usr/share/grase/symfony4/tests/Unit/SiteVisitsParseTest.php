<?php

namespace App\Tests\Unit;

use App\Network\SiteVisits;
use PHPUnit\Framework\TestCase;

class SiteVisitsParseTest extends TestCase
{
    public function testParsesQueryLines(): void
    {
        $now = new \DateTimeImmutable('2026-11-29 16:10:00');
        self::assertSame(
            ['time' => '2026-11-29 16:06:48', 'type' => 'A', 'domain' => 'www.example.com', 'ip' => '10.1.0.2'],
            SiteVisits::parseLine("Nov 29 16:06:48 dnsmasq[3898]: 2 10.1.0.2/41628 query[A] WWW.Example.com. from 10.1.0.2\n", $now)
        );
        // Single-digit day is space padded; log-queries without "extra"
        self::assertSame(
            ['time' => '2026-11-09 08:00:01', 'type' => 'AAAA', 'domain' => 'example.org', 'ip' => '10.1.0.7'],
            SiteVisits::parseLine('Nov  9 08:00:01 dnsmasq[1]: query[AAAA] example.org from 10.1.0.7', $now)
        );
    }

    public function testDecemberLinesReadInJanuaryAreLastYear(): void
    {
        $now = new \DateTimeImmutable('2027-01-01 00:00:30');
        self::assertSame('2026-12-31 23:59:58', SiteVisits::parseLine('Dec 31 23:59:58 dnsmasq[1]: 5 10.1.0.2/1 query[A] a.com from 10.1.0.2', $now)['time']);
    }

    public function testOtherLinesAreIgnored(): void
    {
        $now = new \DateTimeImmutable('2026-11-29 16:10:00');
        foreach ([
            'Nov 29 16:06:48 dnsmasq[3898]: 2 10.1.0.2/41628 forwarded www.example.com to 1.1.1.3',
            'Nov 29 16:06:48 dnsmasq[3898]: 2 10.1.0.2/41628 reply www.example.com is 93.184.216.34',
            'Nov 29 16:06:28 dnsmasq[3898]: using nameserver 1.1.1.3#53',
            'garbage',
        ] as $line) {
            self::assertNull(SiteVisits::parseLine($line, $now), $line);
        }
    }

    public function testRecordable(): void
    {
        self::assertTrue(SiteVisits::isRecordable('A', 'www.facebook.com'));
        self::assertTrue(SiteVisits::isRecordable('AAAA', '_dmarc.example.com'));
        self::assertFalse(SiteVisits::isRecordable('PTR', '2.0.1.10.in-addr.arpa'));
        self::assertFalse(SiteVisits::isRecordable('HTTPS', 'www.facebook.com'));
        self::assertFalse(SiteVisits::isRecordable('A', 'wpad'));
        self::assertFalse(SiteVisits::isRecordable('A', 'printer.lan'));
        self::assertFalse(SiteVisits::isRecordable('A', 'bad name.com'));
    }

    public function testSiteOf(): void
    {
        self::assertSame('facebook.com', SiteVisits::siteOf('static.xx.fbcdn.facebook.com'));
        self::assertSame('example.com.ng', SiteVisits::siteOf('www.example.com.ng'));
        self::assertSame('bbc.co.uk', SiteVisits::siteOf('news.bbc.co.uk'));
        self::assertSame('google.com', SiteVisits::siteOf('google.com'));
        self::assertSame('jumia.ng', SiteVisits::siteOf('www.jumia.ng'));
    }
}
