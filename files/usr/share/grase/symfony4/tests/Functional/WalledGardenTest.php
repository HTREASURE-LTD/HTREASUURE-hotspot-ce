<?php

namespace App\Tests\Functional;

use App\Entity\Radmin\User as AdminUser;
use App\Network\WalledGarden;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Settings > Walled garden
 */
class WalledGardenTest extends WebTestCase
{
    private const SUPER = 'phpunit-wg-super';
    private const ADMIN = 'phpunit-wg-admin';

    private KernelBrowser $client;
    private Connection $db;
    /** @var array<array{args: string[], stdin: string}> */
    private array $calls = [];
    private int $exitCode = 0;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->db = static::getContainer()->get('doctrine.dbal.default_connection');
        try {
            $this->db->executeQuery('SELECT 1 FROM auth LIMIT 1');
        } catch (\Throwable $e) {
            self::markTestSkipped('Test database not available: ' . $e->getMessage());
        }
        $this->cleanup();
        $this->db->insert('auth', ['username' => self::SUPER, 'password' => 'unused', 'role' => 'ROLE_SUPERADMIN']);
        $this->db->insert('auth', ['username' => self::ADMIN, 'password' => 'unused', 'role' => 'ROLE_ADMIN']);
        WalledGarden::$runner = function (array $args, string $stdin): array {
            $this->calls[] = ['args' => $args, 'stdin' => $stdin];

            return [$this->exitCode, ''];
        };
    }

    protected function tearDown(): void
    {
        WalledGarden::$runner = null;
        $this->cleanup();
        parent::tearDown();
    }

    private function cleanup(): void
    {
        $this->db->executeStatement('DELETE FROM auth WHERE username IN (?, ?)', [self::SUPER, self::ADMIN]);
        $this->db->executeStatement("DELETE FROM settings WHERE setting IN ('walledGarden', 'walledGardenRestartPending')");
    }

    private function login(string $user): void
    {
        $this->client->loginUser(static::getContainer()->get('doctrine')->getRepository(AdminUser::class)->find($user));
    }

    private function token(): string
    {
        $crawler = $this->client->request('GET', '/settings/walled-garden');
        self::assertResponseIsSuccessful();

        return (string) $crawler->filter('#walled-garden-add input[name=_token]')->attr('value');
    }

    private function saved(): array
    {
        $raw = $this->db->fetchOne("SELECT value FROM settings WHERE setting = 'walledGarden'");

        return false === $raw ? [] : json_decode($raw, true);
    }

    public function testOnlySuperAdmins(): void
    {
        $this->login(self::ADMIN);
        $this->client->request('GET', '/settings/walled-garden');
        self::assertResponseStatusCodeSame(403);
    }

    public function testAddApplyAndList(): void
    {
        $this->login(self::SUPER);
        $token = $this->token();
        $this->client->request('POST', '/settings/walled-garden/add', ['_token' => $token, 'entry' => 'https://Menu.Example.com.ng/today']);
        self::assertResponseRedirects('/settings/walled-garden');
        $this->client->request('POST', '/settings/walled-garden/add', ['_token' => $token, 'entry' => '192.0.2.0/24']);

        self::assertSame(['menu.example.com.ng', '192.0.2.0/24'], $this->saved());
        self::assertSame(['set'], $this->calls[1]['args']);
        self::assertSame("menu.example.com.ng\n192.0.2.0/24\n", $this->calls[1]['stdin']);

        $crawler = $this->client->request('GET', '/settings/walled-garden');
        $table = $crawler->filter('#walled-garden-table')->text();
        self::assertStringContainsString('menu.example.com.ng', $table);
        self::assertStringContainsString('192.0.2.0/24', $table);
        self::assertCount(0, $crawler->filter('#restart-pending'), 'adding needs no restart');
    }

    public function testInvalidAndDuplicateAreRefused(): void
    {
        $this->login(self::SUPER);
        $token = $this->token();
        $this->client->request('POST', '/settings/walled-garden/add', ['_token' => $token, 'entry' => 'evil.com"; touch /tmp/x']);
        $this->client->request('POST', '/settings/walled-garden/add', ['_token' => $token, 'entry' => 'paystack.com']);
        $this->client->request('POST', '/settings/walled-garden/add', ['_token' => $token, 'entry' => 'example.com']);
        $this->client->request('POST', '/settings/walled-garden/add', ['_token' => $token, 'entry' => '*.EXAMPLE.com']);
        $crawler = $this->client->followRedirect();

        self::assertSame(['example.com'], $this->saved());
        self::assertCount(1, $this->calls, 'the helper only runs for a valid, new entry');
        self::assertStringContainsString('already in the walled garden', $crawler->filter('body')->text());
    }

    public function testHelperFailureSavesNothing(): void
    {
        $this->login(self::SUPER);
        $token = $this->token();
        $this->exitCode = 1;
        $this->client->request('POST', '/settings/walled-garden/add', ['_token' => $token, 'entry' => 'example.com']);
        $crawler = $this->client->followRedirect();

        self::assertSame([], $this->saved());
        self::assertStringContainsString('could not be applied', $crawler->filter('body')->text());
    }

    public function testRemoveNeedsRestartThenRestart(): void
    {
        $this->login(self::SUPER);
        $token = $this->token();
        $this->client->request('POST', '/settings/walled-garden/add', ['_token' => $token, 'entry' => 'a.example.com']);
        $this->client->request('POST', '/settings/walled-garden/add', ['_token' => $token, 'entry' => 'b.example.com']);
        $this->client->request('POST', '/settings/walled-garden/remove', ['_token' => $token, 'entry' => 'a.example.com']);

        self::assertSame(['b.example.com'], $this->saved());
        self::assertSame("b.example.com\n", end($this->calls)['stdin']);
        $crawler = $this->client->request('GET', '/settings/walled-garden');
        self::assertCount(1, $crawler->filter('#restart-pending'));

        $this->client->request('POST', '/settings/walled-garden/restart', ['_token' => $token]);
        self::assertSame(['restart'], end($this->calls)['args']);
        $crawler = $this->client->request('GET', '/settings/walled-garden');
        self::assertCount(0, $crawler->filter('#restart-pending'));
    }

    public function testCsrfIsRequired(): void
    {
        $this->login(self::SUPER);
        $this->client->request('POST', '/settings/walled-garden/add', ['_token' => 'wrong', 'entry' => 'example.com']);
        self::assertResponseStatusCodeSame(403);
        self::assertSame([], $this->calls);
    }

    public function testFullListIsRefused(): void
    {
        $entries = array_map(static fn (int $i) => "site{$i}.example.com", range(1, WalledGarden::MAX_ENTRIES));
        $this->db->insert('settings', ['setting' => 'walledGarden', 'value' => json_encode($entries)]);
        $this->login(self::SUPER);
        $this->client->request('POST', '/settings/walled-garden/add', ['_token' => $this->token(), 'entry' => 'one-more.example.com']);
        self::assertCount(WalledGarden::MAX_ENTRIES, $this->saved());
        self::assertSame([], $this->calls);
    }
}
