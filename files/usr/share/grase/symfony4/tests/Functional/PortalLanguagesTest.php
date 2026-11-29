<?php

namespace App\Tests\Functional;

use App\EventSubscriber\PortalLocaleSubscriber;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\BrowserKit\Cookie;

/**
 * The captive portal in English, Pidgin, Yoruba, Hausa and Igbo
 */
class PortalLanguagesTest extends WebTestCase
{
    private const PORTAL_URL = '/uam?res=notyet&challenge=00112233445566778899aabbccddeeff&uamip=10.1.0.1&uamport=3990';

    public function testChoosingALanguage(): void
    {
        $client = static::createClient();
        $client->request('GET', self::PORTAL_URL . '&lang=yo');
        self::assertResponseIsSuccessful();
        self::assertSame('yo', $client->getCrawler()->filter('html')->attr('lang'));
        self::assertSelectorTextContains('#voucher-form', 'Wọlé pẹ̀lú voucher rẹ');
        self::assertSelectorTextContains('.portal__lang--current', 'Yorùbá');
        $cookie = $client->getCookieJar()->get(PortalLocaleSubscriber::COOKIE);
        self::assertNotNull($cookie);
        self::assertSame('yo', $cookie->getValue());

        // Remembered without ?lang
        $client->request('GET', self::PORTAL_URL);
        self::assertSame('yo', $client->getCrawler()->filter('html')->attr('lang'));

        // The picker keeps the portal's own parameters
        $href = $client->getCrawler()->filter('.portal__langs a[lang=ha]')->attr('href');
        self::assertStringContainsString('challenge=00112233445566778899aabbccddeeff', $href);
        self::assertStringContainsString('lang=ha', $href);
        $client->request('GET', $href);
        self::assertSelectorTextContains('#voucher-form', 'Shiga da voucher ɗinka');
    }

    public function testPhoneLanguageAndFallback(): void
    {
        $client = static::createClient();
        $client->request('GET', self::PORTAL_URL, [], [], ['HTTP_ACCEPT_LANGUAGE' => 'ig-NG,ig;q=0.9,en;q=0.5']);
        self::assertSame('ig', $client->getCrawler()->filter('html')->attr('lang'));

        $client->getCookieJar()->clear();
        $client->request('GET', self::PORTAL_URL, [], [], ['HTTP_ACCEPT_LANGUAGE' => 'fr-FR,fr;q=0.9']);
        self::assertSame('en', $client->getCrawler()->filter('html')->attr('lang'));

        // An unknown ?lang is ignored and not remembered
        $client->request('GET', self::PORTAL_URL . '&lang=xx');
        self::assertSame('en', $client->getCrawler()->filter('html')->attr('lang'));
        self::assertNull($client->getCookieJar()->get(PortalLocaleSubscriber::COOKIE));
    }

    public function testPortalMessagesForJavaScriptAreTranslated(): void
    {
        $client = static::createClient();
        $client->request('GET', self::PORTAL_URL . '&lang=pcm');
        self::assertStringContainsString('Login no work. Check your username and password.', (string) $client->getResponse()->getContent());
    }

    public function testBlockedPage(): void
    {
        $client = static::createClient();
        $client->getCookieJar()->set(new Cookie(PortalLocaleSubscriber::COOKIE, 'ha'));
        $client->request('GET', '/blocked?site=example.com');
        self::assertSelectorTextContains('body', 'An toshe example.com a wannan Wi-Fi.');
    }

    public function testAdminPagesStayEnglish(): void
    {
        $client = static::createClient();
        $client->getCookieJar()->set(new Cookie(PortalLocaleSubscriber::COOKIE, 'yo'));
        $client->request('GET', '/login?lang=yo');
        self::assertSame('en', $client->getRequest()->getLocale());
    }

    /**
     * Every translation only uses keys the English has, with the same placeholders
     * (a missing message falls back to English)
     */
    public function testTranslationsMatchTheEnglish(): void
    {
        $dir = dirname(__DIR__, 2) . '/translations';
        $read = static function (string $file): array {
            $xml = simplexml_load_file($file);
            $xml->registerXPathNamespace('x', 'urn:oasis:names:tc:xliff:document:2.0');
            $units = [];
            foreach ($xml->xpath('//x:unit') as $unit) {
                $units[(string) $unit['name']] = (string) $unit->segment->target;
            }

            return $units;
        };
        foreach (['messages+intl-icu', 'js'] as $domain) {
            $en = $read("$dir/$domain.en.xlf");
            foreach (array_keys(PortalLocaleSubscriber::LANGUAGES) as $lang) {
                if ('en' === $lang) {
                    continue;
                }
                $units = $read("$dir/$domain.$lang.xlf");
                self::assertNotEmpty($units, "$domain.$lang");
                foreach ($units as $key => $text) {
                    self::assertArrayHasKey($key, $en, "$domain.$lang: $key is not an English key");
                    preg_match_all('/\{\w+\}|%\w+%/', $en[$key], $want);
                    preg_match_all('/\{\w+\}|%\w+%/', $text, $got);
                    sort($want[0]);
                    sort($got[0]);
                    self::assertSame($want[0], $got[0], "$domain.$lang: placeholders of $key");
                    self::assertNotSame('', trim($text), "$domain.$lang: $key is empty");
                }
            }
        }
    }
}
