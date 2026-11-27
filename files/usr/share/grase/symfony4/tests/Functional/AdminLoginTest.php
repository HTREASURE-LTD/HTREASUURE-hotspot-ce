<?php

namespace App\Tests\Functional;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * End-to-end admin authentication tests against a real MariaDB/MySQL database.
 *
 * Requires DATABASE_URL pointing at a database loaded with
 * files/usr/share/dbconfig-common/data/grase-db/install/mysql and migrated
 * (bin/console grase:db:upgrade-migration-metadata && bin/console doctrine:migrations:migrate).
 */
class AdminLoginTest extends WebTestCase
{
    private const USER = 'phpunit-admin';
    private const PASSWORD = 'correct horse battery staple';

    private KernelBrowser $client;
    private Connection $db;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->db = static::getContainer()->get('doctrine.dbal.default_connection');
        try {
            $this->db->executeQuery('SELECT 1 FROM auth LIMIT 1');
        } catch (\Throwable $e) {
            self::markTestSkipped('Test database not available: ' . $e->getMessage());
        }
        $this->db->delete('auth', ['username' => self::USER]);
        $salt = 'a1b2c3d4e';
        // Legacy GRASE sha1salt hash, as found in upgraded installs
        $this->db->insert('auth', [
            'username' => self::USER,
            'password' => $salt . sha1($salt . self::PASSWORD),
            'role'     => 'ROLE_SUPERADMIN',
        ]);
        static::getContainer()->get('cache.rate_limiter')->clear();
    }

    protected function tearDown(): void
    {
        $this->db->delete('auth', ['username' => self::USER]);
        parent::tearDown();
    }

    private function submitLogin(string $password, bool $withCsrf = true): void
    {
        $crawler = $this->client->request('GET', '/login');
        self::assertResponseIsSuccessful();
        $form = $crawler->filter('form')->form(['_username' => self::USER, '_password' => $password]);
        if (!$withCsrf) {
            $form['_csrf_token'] = 'forged';
        }
        $this->client->submit($form);
    }

    public function testAnonymousIsRedirectedToLogin(): void
    {
        $this->client->request('GET', '/');
        self::assertResponseRedirects('/login');
    }

    public function testLoginFormHasCsrfToken(): void
    {
        $crawler = $this->client->request('GET', '/login');
        self::assertResponseIsSuccessful();
        self::assertNotEmpty($crawler->filter('input[name="_csrf_token"]')->attr('value'));
    }

    public function testForgedCsrfTokenIsRejected(): void
    {
        $this->submitLogin(self::PASSWORD, false);
        self::assertResponseRedirects('/login');
        $this->client->request('GET', '/');
        self::assertResponseRedirects('/login');
    }

    public function testLegacyPasswordLogsInAndIsUpgraded(): void
    {
        $this->submitLogin(self::PASSWORD);
        self::assertResponseRedirects();
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();

        $hash = $this->db->fetchOne('SELECT password FROM auth WHERE username = ?', [self::USER]);
        self::assertStringStartsNotWith('a1b2c3d4e', $hash, 'legacy hash should have been replaced');
        self::assertNotFalse(password_get_info($hash)['algo'], 'password should now be a modern hash');
        self::assertTrue(password_verify(self::PASSWORD, $hash));

        // The session must survive further requests (user serialization / refresh)
        $this->client->request('GET', '/groups/');
        self::assertResponseIsSuccessful();
        $this->client->request('GET', '/audit');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('#sidebar_menu');
    }

    public function testWrongPasswordFailsAndIsAudited(): void
    {
        $this->submitLogin('not the password');
        self::assertResponseRedirects('/login');
        $logged = $this->db->fetchOne(
            "SELECT COUNT(*) FROM audit_log WHERE message = 'audit.login.failed' AND context LIKE ?",
            ['%' . self::USER . '%']
        );
        self::assertGreaterThan(0, (int) $logged);
    }

    public function testLoginIsThrottledAfterRepeatedFailures(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->submitLogin('wrong-' . $i);
        }
        // Even the correct password is now refused for this username/IP
        $this->submitLogin(self::PASSWORD);
        self::assertResponseRedirects('/login');
        $crawler = $this->client->followRedirect();
        self::assertStringContainsStringIgnoringCase('too many', $crawler->filter('body')->text());
    }
}
