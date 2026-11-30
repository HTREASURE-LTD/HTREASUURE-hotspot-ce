<?php

namespace App\Tests\Unit;

use App\Sms\TermiiSms;
use PHPUnit\Framework\TestCase;

class TermiiSmsTest extends TestCase
{
    public function testNormalisePhone(): void
    {
        foreach (['08031234567', '0803 123 4567', '+234 803 123 4567', '2348031234567', '(0803) 123-4567'] as $input) {
            self::assertSame('2348031234567', TermiiSms::normalisePhone($input), $input);
        }
        self::assertSame('2349161234567', TermiiSms::normalisePhone('09161234567'));
        foreach (['', '0803123456', '080312345678', '02012345678', '+44 7700 900123', 'abc', '2340801234567'] as $input) {
            self::assertNull(TermiiSms::normalisePhone($input), $input);
        }
    }

    public function testMaskPhone(): void
    {
        self::assertSame('0803•••4567', TermiiSms::maskPhone('2348031234567'));
    }

    public function testOnlyTermiiAddresses(): void
    {
        self::assertSame('https://api.ng.termii.com', TermiiSms::validUrl('https://api.ng.termii.com/'));
        self::assertSame('https://v3.api.termii.com', TermiiSms::validUrl(' https://V3.api.termii.com '));
        foreach (['http://api.ng.termii.com', 'https://termii.com.evil.example', 'https://evil.example/termii.com', 'https://user@api.ng.termii.com',
            'https://api.ng.termii.com:8443', 'https://api.ng.termii.com/api', 'https://notermii.com', ''] as $url) {
            self::assertNull(TermiiSms::validUrl($url), $url);
        }
    }

    public function testSender(): void
    {
        self::assertTrue(TermiiSms::validSender('MamaPut'));
        self::assertTrue(TermiiSms::validSender('HT Hotspot'));
        self::assertFalse(TermiiSms::validSender('ab'));
        self::assertFalse(TermiiSms::validSender('TooLongSenderID'));
        self::assertFalse(TermiiSms::validSender('Wi-Fi!'));
    }

    public function testPlainText(): void
    {
        self::assertSame('Mama Put Cafe Wi-Fi: N200', TermiiSms::plain('Mama Put Café Wi-Fi: ₦200'));
        self::assertSame("Ade's Shop", TermiiSms::plain('Adé’s Shop'));
    }

    public function testDeviceName(): void
    {
        self::assertTrue(TermiiSms::validDevice('MamaPut WA'));
        self::assertTrue(TermiiSms::validDevice('device_1-main'));
        self::assertFalse(TermiiSms::validDevice(''));
        self::assertFalse(TermiiSms::validDevice('<script>'));
        self::assertFalse(TermiiSms::validDevice(str_repeat('a', 51)));
    }

    public function testSentChannels(): void
    {
        self::assertSame(['sms'], TermiiSms::sentChannels('termii-1'));
        self::assertSame(['whatsapp'], TermiiSms::sentChannels('WhatsApp: wa-1'));
        self::assertSame(['sms', 'whatsapp'], TermiiSms::sentChannels('SMS: a; WhatsApp: b'));
        self::assertSame(['sms'], TermiiSms::sentChannels('SMS: a; WhatsApp failed: Termii: no device'));
        self::assertSame(['whatsapp'], TermiiSms::sentChannels('SMS failed: Termii: x; WhatsApp: b'));
    }
}
