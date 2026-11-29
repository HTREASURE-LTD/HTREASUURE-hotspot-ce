<?php

namespace App\Tests\Functional;

use App\Entity\Radmin\User as AdminUser;
use App\Network\BlockedSites;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Settings > Blocked sites, and the page customers see
 */
class BlockedSitesTest extends WebTestCase
{
    private const SUPER = 'phpunit-bs-super';
    private const ADMIN = 'phpunit-bs-admin';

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
            $this->db->executeQuery('SELECT 1 FROM blocked_site LIMIT 1');
        } catch (\Throwable $e) {
            self::markTestSkipped('Test database not available: ' . $e->getMessage());
        }
        $this->cleanup();
        $this->db->insert('auth', ['username' => self::SUPER, 'password' => 'unused', 'role' => 'ROLE_SUPERADMIN']);
        $this->db->insert('auth', ['username' => self::ADMIN, 'password' => 'unused', 'role' => 'ROLE_ADMIN']);
        BlockedSites::$runner = function (array $args, string $stdin): array {
            $this->calls[] = ['args' => $args, 'stdin' => $stdin];

            return [$this->exitCode, ''];
        };
    }

    protected function tearDown(): void
    {
        BlockedSites::$runner = null;
        $this->cleanup();
        parent::tearDown();
    }

    private function cleanup(): void
    {
        $this->db->executeStatement('DELETE FROM auth WHERE username IN (?, ?)', [self::SUPER, self::ADMIN]);
        $this->db->executeStatement('DELETE FROM blocked_site');
        $this->db->executeStatement("DELETE FROM settings WHERE setting = 'walledGarden'");
    }

    private function login(string $user): void
    {
        $this->client->loginUser(static::getContainer()->get('doctrine')->getRepository(AdminUser::class)->find($user));
    }

    private function token(): string
    {
        $crawler = $this->client->request('GET', '/settings/blocked-sites');
        self::assertResponseIsSuccessful();

        return (string) $crawler->filter('#blocked-add input[name=_token]')->attr('value');
    }

    private function blocked(): array
    {
        return $this->db->fetchFirstColumn('SELECT domain FROM blocked_site ORDER BY domain');
    }

    public function testOnlySuperAdmins(): void
    {
        $this->login(self::ADMIN);
        $this->client->request('GET', '/settings/blocked-sites');
        self::assertResponseStatusCodeSame(403);
    }

    public function testBlockSeveralAtOnce(): void
    {
        $this->login(self::SUPER);
        $this->client->request('POST', '/settings/blocked-sites/add', ['_token' => $this->token(),
            'domains' => "https://www.Example.com/x\nfoo.example.org, not a site\nexample.com.ng\n*.example.org"]);
        self::assertResponseRedirects('/settings/blocked-sites');
        $crawler = $this->client->followRedirect();

        self::assertSame(['example.com.ng', 'example.org', 'foo.example.org', 'www.example.com'], $this->blocked());
        self::assertSame(['set'], $this->calls[0]['args']);
        self::assertSame("example.com.ng\nexample.org\nfoo.example.org\nwww.example.com\n", $this->calls[0]['stdin']);
        $body = $crawler->filter('body')->text();
        self::assertStringContainsString('sites blocked', $body);
        self::assertStringContainsString('Not a domain, not blocked', $body);
        self::assertStringContainsString('www.example.com', $crawler->filter('#blocked-table')->text());
    }

    public function testPaymentAndWalledGardenSitesAreNeverBlocked(): void
    {
        $this->db->insert('settings', ['setting' => 'walledGarden', 'value' => json_encode(['menu.mybusiness.com.ng'])]);
        $this->login(self::SUPER);
        $this->client->request('POST', '/settings/blocked-sites/add', ['_token' => $this->token(),
            'domains' => "checkout.paystack.com\nmybusiness.com.ng\nflutterwave.com"]);
        $crawler = $this->client->followRedirect();

        self::assertSame([], $this->blocked());
        self::assertSame([], $this->calls);
        self::assertStringContainsString('needed for paid access or is in the walled garden', $crawler->filter('body')->text());
    }

    public function testPresetBlockAndUnblock(): void
    {
        $this->login(self::SUPER);
        $token = $this->token();
        $this->client->request('POST', '/settings/blocked-sites/add', ['_token' => $token, 'preset' => 'betting']);
        self::assertSame(count(BlockedSites::PRESETS['betting']), count($this->blocked()));
        self::assertSame('betting', $this->db->fetchOne("SELECT category FROM blocked_site WHERE domain = 'bet9ja.com'"));

        $crawler = $this->client->request('GET', '/settings/blocked-sites');
        self::assertStringContainsString('Unblock all', $crawler->filter('#blocked-presets')->text());

        $this->client->request('POST', '/settings/blocked-sites/remove', ['_token' => $token, 'preset' => 'betting']);
        self::assertSame([], $this->blocked());
        self::assertSame('', end($this->calls)['stdin']);

        $this->client->request('POST', '/settings/blocked-sites/add', ['_token' => $token, 'preset' => 'nope']);
        self::assertResponseStatusCodeSame(404);
    }

    public function testUnblockOne(): void
    {
        $this->login(self::SUPER);
        $token = $this->token();
        $this->client->request('POST', '/settings/blocked-sites/add', ['_token' => $token, 'domains' => "a.example.com b.example.com"]);
        $this->client->request('POST', '/settings/blocked-sites/remove', ['_token' => $token, 'domain' => 'a.example.com']);
        self::assertSame(['b.example.com'], $this->blocked());
        self::assertSame("b.example.com\n", end($this->calls)['stdin']);
    }

    public function testHelperFailureSavesNothing(): void
    {
        $this->login(self::SUPER);
        $token = $this->token();
        $this->exitCode = 1;
        $this->client->request('POST', '/settings/blocked-sites/add', ['_token' => $token, 'domains' => 'example.com']);
        $crawler = $this->client->followRedirect();
        self::assertSame([], $this->blocked());
        self::assertStringContainsString('could not be applied', $crawler->filter('body')->text());
    }

    public function testCsrfIsRequired(): void
    {
        $this->login(self::SUPER);
        $this->client->request('POST', '/settings/blocked-sites/add', ['_token' => 'bad', 'domains' => 'example.com']);
        self::assertResponseStatusCodeSame(403);
        self::assertSame([], $this->calls);
    }

    public function testBlockedPageIsPublicAndSafe(): void
    {
        $this->client->request('GET', '/blocked', ['site' => 'www.bet9ja.com:80']);
        self::assertResponseStatusCodeSame(403);
        self::assertSelectorTextContains('#blocked-card', 'www.bet9ja.com is blocked on this Wi-Fi.');

        $this->client->request('GET', '/blocked', ['site' => '<script>alert(1)</script>.com']);
        self::assertSelectorTextContains('#blocked-card', 'The site you tried to open is blocked');
        self::assertStringNotContainsString('<script>alert', $this->client->getResponse()->getContent());
    }
}
