<?php

namespace App\Tests\Functional;

use App\Backup\BackupManager;
use App\Entity\Radmin\User as AdminUser;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Admin > Backups (the sudo helper is replaced by BackupManager::$runner)
 */
class BackupsTest extends WebTestCase
{
    private const SUPER = 'phpunit-backups-super';
    private const ADMIN = 'phpunit-backups-admin';

    private KernelBrowser $client;
    private Connection $db;
    /** @var list<array<string>> */
    private array $calls = [];
    private int $runCode = 0;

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
        BackupManager::$runner = function (array $args): array {
            $this->calls[] = $args;

            return match ($args[0]) {
                'list'     => [0, "nightly 20261129-021700 61440 1\nupgrade 20261128-200106 2097152 1\nnightly 20261127-021700 60000 0\nbogus line\n", ''],
                'run'      => 0 === $this->runCode ? [0, '', ''] : [1, '', "ht-hotspot-backup: database dump failed: mariadb-dump: Got error: 2002\n"],
                'download' => [0, 'TAR:' . implode('/', array_slice($args, 1)), ''],
                default    => [2, '', 'usage'],
            };
        };
    }

    protected function tearDown(): void
    {
        BackupManager::$runner = null;
        $this->cleanup();
        parent::tearDown();
    }

    private function cleanup(): void
    {
        $this->db->executeStatement('DELETE FROM auth WHERE username IN (?, ?)', [self::SUPER, self::ADMIN]);
    }

    private function login(string $user = self::SUPER): void
    {
        $this->client->loginUser(static::getContainer()->get('doctrine')->getRepository(AdminUser::class)->find($user));
    }

    public function testListsBackups(): void
    {
        $this->login();
        $this->client->request('GET', '/backups');
        self::assertResponseIsSuccessful();
        self::assertCount(3, $this->client->getCrawler()->filter('#backups-table tbody tr'));
        self::assertSelectorTextContains('#backups-table', 'Sun 29 Nov 2026, 02:17');
        self::assertSelectorTextContains('#backups-table', 'Before an upgrade');
        self::assertSelectorTextContains('#backups-table', '2.0 MB');
        self::assertSelectorTextContains('#backups-table tbody tr:nth-child(3)', 'older format');
    }

    public function testBackUpNow(): void
    {
        $this->login();
        $this->client->submit($this->client->request('GET', '/backups')->filter('#backup-now-form')->form());
        self::assertResponseRedirects('/backups');
        self::assertContains(['run'], $this->calls);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-success', 'Backup made');

        $this->runCode = 1;
        $this->client->submit($this->client->request('GET', '/backups')->filter('#backup-now-form')->form());
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-danger', 'database dump failed: mariadb-dump: Got error: 2002');
    }

    public function testDownload(): void
    {
        $this->login();
        $audit = fn () => (int) $this->db->fetchOne("SELECT COUNT(*) FROM audit_log WHERE message = 'backups.download_audit' AND context LIKE ?", ['%20261129-021700%']);
        $before = $audit();
        $crawler = $this->client->request('GET', '/backups');
        $this->client->submit($crawler->filter('#backups-table form')->first()->form());
        self::assertResponseIsSuccessful();
        $response = $this->client->getResponse();
        self::assertSame('attachment; filename="ht-hotspot-backup-20261129-021700.tar"', $response->headers->get('Content-Disposition'));
        self::assertSame('TAR:nightly/20261129-021700', $this->client->getInternalResponse()->getContent());
        self::assertSame($before + 1, $audit());
    }

    public function testDownloadOnlyListedBackups(): void
    {
        $this->login();
        $token = $this->client->request('GET', '/backups')->filter('#backups-table input[name=_token]')->first()->attr('value');
        foreach ([['nightly', '../../etc'], ['nightly', '20991231-000000'], ['other', '20261129-021700']] as [$kind, $name]) {
            $this->client->request('POST', '/backups/download', ['_token' => $token, 'kind' => $kind, 'name' => $name]);
            self::assertResponseStatusCodeSame(404);
        }
        $this->client->request('POST', '/backups/download', ['_token' => 'wrong', 'kind' => 'nightly', 'name' => '20261129-021700']);
        self::assertResponseStatusCodeSame(403);
        self::assertSame([], array_values(array_filter($this->calls, static fn (array $c) => 'download' === $c[0])));
    }

    public function testHelperMissing(): void
    {
        BackupManager::$runner = static fn () => [1, '', 'sudo: a password is required'];
        $this->login();
        $this->client->request('GET', '/backups');
        self::assertSelectorExists('#backups-unavailable');
    }

    public function testOnlySuperAdmins(): void
    {
        $this->login(self::ADMIN);
        $this->client->request('GET', '/backups');
        self::assertResponseStatusCodeSame(403);
    }
}
