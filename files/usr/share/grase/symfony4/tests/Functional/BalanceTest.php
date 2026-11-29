<?php

namespace App\Tests\Functional;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Portal "Check what's left" (/uam/balance)
 */
class BalanceTest extends WebTestCase
{
    private const USER = 'phpunit-bal';
    private const PASS = 'pw-k3x9';
    private const PORTAL_URL = '/uam?res=notyet&challenge=00112233445566778899aabbccddeeff&uamip=10.1.0.1&uamport=3990';

    private KernelBrowser $client;
    private Connection $db;
    private string $token = '';

    protected function setUp(): void
    {
        $this->client = static::createClient();
        // Each test is a fresh client IP for the rate limiter
        $this->client->setServerParameter('REMOTE_ADDR', '10.1.0.' . random_int(2, 250));
        $this->db = static::getContainer()->get('doctrine.dbal.default_connection');
        try {
            $this->db->executeQuery('SELECT 1 FROM radcheck LIMIT 1');
        } catch (\Throwable $e) {
            self::markTestSkipped('Test database not available: ' . $e->getMessage());
        }
        $this->cleanup();
        $this->db->insert('users', ['username' => self::USER]);
        $this->check('Cleartext-Password', self::PASS);
        $crawler = $this->client->request('GET', self::PORTAL_URL);
        self::assertSelectorExists('#balance-box #balance-form');
        $this->token = json_decode($crawler->filter('#portal-i18n')->text(), true)['balance_token'];
    }

    protected function tearDown(): void
    {
        $this->cleanup();
        parent::tearDown();
    }

    private function cleanup(): void
    {
        $this->db->executeStatement("DELETE FROM radcheck WHERE UserName LIKE 'phpunit-bal%'");
        $this->db->executeStatement("DELETE FROM radacct WHERE UserName LIKE 'phpunit-bal%'");
        $this->db->executeStatement("DELETE FROM users WHERE username LIKE 'phpunit-bal%'");
    }

    private function check(string $attribute, string $value, string $op = ':='): void
    {
        $this->db->insert('radcheck', ['UserName' => self::USER, 'Attribute' => $attribute, 'op' => $op, 'Value' => $value]);
    }

    private function used(int $seconds, int $down, int $up): void
    {
        $this->db->insert('radacct', [
            'AcctSessionId' => substr(md5(uniqid('', true)), 0, 16), 'AcctUniqueId' => md5(uniqid('', true)),
            'UserName' => self::USER, 'NASIPAddress' => '127.0.0.1', 'AcctStartTime' => date('Y-m-d H:i:s', time() - 7200),
            'AcctStopTime' => date('Y-m-d H:i:s', time() - 7200 + $seconds), 'AcctSessionTime' => $seconds,
            'AcctInputOctets' => $down, 'AcctOutputOctets' => $up, 'CalledStationId' => '', 'CallingStationId' => 'AA-BB-CC-DD-EE-FF',
        ]);
    }

    private function ask(string $username = self::USER, string $password = self::PASS, ?string $token = null): array
    {
        $this->client->request('POST', '/uam/balance', ['username' => $username, 'password' => $password, '_token' => $token ?? $this->token]);
        self::assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));

        return json_decode((string) $this->client->getResponse()->getContent(), true);
    }

    public function testRemainingTimeAndData(): void
    {
        $this->check('Max-All-Session', '3600');
        $this->check('Max-Octets', (string) (100 * 1024 * 1024));
        $this->check('Expiration', date('F d Y H:i:s', strtotime('+2 days 10:00')));
        $this->used(600, 8 * 1024 * 1024, 2 * 1024 * 1024);
        $this->used(300, 0, 0);

        $r = $this->ask();
        self::assertTrue($r['ok']);
        self::assertSame(2700, $r['time_left']);
        self::assertSame(90 * 1024 * 1024, $r['data_left']);
        self::assertSame(date('Y-m-d', strtotime('+2 days')) . ' 10:00', $r['expires']);
        self::assertFalse($r['expired']);
        self::assertFalse($r['used_up']);
        self::assertFalse($r['locked']);
    }

    public function testNoLimitsAndExpireAfterFirstLogin(): void
    {
        $this->check('GRASE-ExpireAfter', '1 week');
        $r = $this->ask();
        self::assertNull($r['time_left']);
        self::assertNull($r['data_left']);
        self::assertNull($r['expires']);
        self::assertSame('1 week', $r['activates_on_login']);
    }

    public function testWrongPasswordAndUnknownVoucherLookTheSame(): void
    {
        self::assertSame(['ok' => false, 'error' => 'balance_wrong'], $this->ask(self::USER, 'nope'));
        self::assertSame(['ok' => false, 'error' => 'balance_wrong'], $this->ask('phpunit-bal-nobody', self::PASS));
        self::assertSame(['ok' => false, 'error' => 'balance_wrong'], $this->ask(self::USER, ''));
    }

    public function testExpiredUsedUpAndLocked(): void
    {
        $this->check('Max-All-Session', '600');
        $this->check('Expiration', date('F d Y H:i:s', strtotime('-1 hour')));
        $this->check('Auth-Type', 'Reject');
        $this->used(900, 0, 0);
        $r = $this->ask();
        self::assertSame(0, $r['time_left']);
        self::assertTrue($r['used_up']);
        self::assertTrue($r['expired']);
        self::assertTrue($r['locked']);
    }

    public function testCsrfAndRateLimit(): void
    {
        $this->client->request('POST', '/uam/balance', ['username' => self::USER, 'password' => self::PASS, '_token' => 'bad']);
        self::assertResponseStatusCodeSame(400);

        // Test limit: 5 per minute per IP
        for ($i = 0; $i < 5; $i++) {
            self::assertFalse($this->ask(self::USER, 'guess' . $i)['ok']);
        }
        $r = $this->ask();
        self::assertResponseStatusCodeSame(429);
        self::assertSame('balance_too_many', $r['error']);
    }
}
