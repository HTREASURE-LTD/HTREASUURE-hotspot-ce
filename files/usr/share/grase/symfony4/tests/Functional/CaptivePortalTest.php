<?php

namespace App\Tests\Functional;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Public captive portal endpoints (no admin login).
 */
class CaptivePortalTest extends WebTestCase
{
    public function testPreloginRedirectIgnoresHostHeader(): void
    {
        $client = static::createClient();
        $client->request('GET', '/uam', [], [], ['HTTP_HOST' => 'evil.example.com']);
        self::assertResponseRedirects();
        $location = $client->getResponse()->headers->get('Location');
        self::assertStringNotContainsString('evil.example.com', $location);
        self::assertMatchesRegularExpression('#^http://[0-9a-fA-F.:]+:3990/prelogin$#', $location);
    }

    public function testLoginPageRendersForChilliResult(): void
    {
        $client = static::createClient();
        $client->request('GET', '/uam', ['res' => 'notyet', 'challenge' => 'abcdef0123456789', 'userurl' => 'javascript:alert(1)']);
        self::assertResponseIsSuccessful();
        self::assertStringNotContainsString('javascript:alert(1)', $client->getResponse()->getContent());
    }

    public function testTosLoginRejectsUnsafeCallback(): void
    {
        $client = static::createClient();
        $client->request('GET', '/uam/toslogin', ['callback' => 'alert(document.cookie)//']);
        self::assertResponseStatusCodeSame(400);
    }

    public function testTosLoginWithSafeCallbackReturnsJsonp(): void
    {
        $client = static::createClient();
        $client->request('GET', '/uam/toslogin', ['callback' => 'jQuery123_456', 'challenge' => 'not-hex']);
        self::assertResponseIsSuccessful();
        $body = $client->getResponse()->getContent();
        self::assertStringContainsString('jQuery123_456(', $body);
        self::assertStringContainsString('"success":false', $body);
    }

    public function testAdminPagesRequireLogin(): void
    {
        $client = static::createClient();
        foreach (['/users', '/groups/', '/settings/network', '/settings/advanced/data', '/audit'] as $url) {
            $client->request('GET', $url);
            self::assertResponseRedirects('/login', null, "$url should require login");
        }
    }
}
