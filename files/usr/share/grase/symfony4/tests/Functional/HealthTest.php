<?php

namespace App\Tests\Functional;

use App\Entity\Radmin\User as AdminUser;
use App\Entity\Setting;
use App\Health\HealthChecks;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * System health: services, disk, nightly backup, payments
 */
class HealthTest extends WebTestCase
{
    private array $savedHooks = [];
    private const ADMIN = 'phpunit-health';
    private const EMAIL = 'health@phpunit.test';

    private KernelBrowser $client;
    private Connection $db;
    private string $statusFile;
    private mixed $savedPayments;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->db = static::getContainer()->get('doctrine.dbal.default_connection');
        try {
            $this->db->executeQuery('SELECT 1 FROM payment LIMIT 1');
        } catch (\Throwable $e) {
            self::markTestSkipped('Test database not available: ' . $e->getMessage());
        }
        $this->statusFile = sys_get_temp_dir() . '/' . uniqid('backup-status', true) . '.json';
        // Put back as found (tests/bootstrap.php sets the default)
        $this->savedHooks = [HealthChecks::$backupStatusFile, HealthChecks::$serviceStates, HealthChecks::$disk];
        HealthChecks::$backupStatusFile = $this->statusFile;
        HealthChecks::$serviceStates = ['ht-hotspot-chilli' => 'active', 'freeradius' => 'active', 'mariadb' => 'active'];
        HealthChecks::$disk = ['free' => 50e9, 'total' => 100e9];
        $this->backup(true, '-2 hours');
        $this->savedPayments = $this->db->fetchOne('SELECT value FROM settings WHERE setting = ?', [Setting::PAYMENTS_ENABLED]);
        $this->db->delete('settings', ['setting' => Setting::PAYMENTS_ENABLED]);
        $this->db->executeStatement('DELETE FROM payment WHERE email = ?', [self::EMAIL]);
        $this->db->delete('auth', ['username' => self::ADMIN]);
        $this->db->insert('auth', ['username' => self::ADMIN, 'password' => 'unused', 'role' => 'ROLE_SUPERADMIN']);
    }

    protected function tearDown(): void
    {
        [HealthChecks::$backupStatusFile, HealthChecks::$serviceStates, HealthChecks::$disk] = $this->savedHooks;
        @unlink($this->statusFile);
        $this->db->executeStatement('DELETE FROM payment WHERE email = ?', [self::EMAIL]);
        $this->db->delete('settings', ['setting' => Setting::PAYMENTS_ENABLED]);
        if (false !== $this->savedPayments) {
            $this->db->insert('settings', ['setting' => Setting::PAYMENTS_ENABLED, 'value' => $this->savedPayments]);
        }
        $this->db->delete('auth', ['username' => self::ADMIN]);
        parent::tearDown();
    }

    private function backup(bool $ok, string $when, string $message = 'ok'): void
    {
        file_put_contents($this->statusFile, json_encode(['time' => date('c', strtotime($when)), 'ok' => $ok, 'message' => $message]));
    }

    private function levels(): array
    {
        $out = [];
        foreach (static::getContainer()->get(HealthChecks::class)->run(false) as $c) {
            $out[$c['check']] = $c['level'];
        }

        return $out;
    }

    public function testAllGood(): void
    {
        self::assertSame(['service:ht-hotspot-chilli' => 'ok', 'service:freeradius' => 'ok', 'service:mariadb' => 'ok', 'disk' => 'ok', 'backup' => 'ok'], $this->levels());
        self::assertSame([], static::getContainer()->get(HealthChecks::class)->problems(false));
    }

    public function testProblemsAreFound(): void
    {
        HealthChecks::$serviceStates['freeradius'] = 'failed';
        HealthChecks::$disk = ['free' => 1.5e9, 'total' => 100e9];
        $this->backup(false, '-1 hour', 'database dump failed');
        $levels = $this->levels();
        self::assertSame('danger', $levels['service:freeradius']);
        self::assertSame('danger', $levels['disk'], 'under 5% free');
        self::assertSame('danger', $levels['backup']);
        $problems = static::getContainer()->get(HealthChecks::class)->problems(false);
        self::assertSame('danger', $problems[0]['level'], 'most serious first');

        HealthChecks::$disk = ['free' => 8.9e9, 'total' => 300e9];
        self::assertSame('warning', $this->levels()['disk'], '3% but 8 GB: a warning, not a problem');
        HealthChecks::$disk = ['free' => 30e9, 'total' => 1000e9];
        self::assertSame('ok', $this->levels()['disk'], '3% of a big disk is plenty');

        @unlink($this->statusFile);
        self::assertSame('warning', $this->levels()['backup'], 'no backup yet');
        $this->backup(true, '-3 days');
        self::assertSame('warning', $this->levels()['backup'], 'backup too old');
    }

    public function testFailingAndStuckPayments(): void
    {
        $this->db->insert('settings', ['setting' => Setting::PAYMENTS_ENABLED, 'value' => json_encode(true)]);
        $row = static fn (string $ref, string $status, string $created) => [
            'reference' => $ref, 'provider' => 'paystack', 'plan_name' => 'x', 'group_id' => 1, 'amount_kobo' => 100,
            'email' => self::EMAIL, 'status' => $status, 'created_at' => date('Y-m-d H:i:s', strtotime($created)),
        ];
        foreach (['HT-AAAAAAAAAAAAAAAAAAA1', 'HT-AAAAAAAAAAAAAAAAAAA2', 'HT-AAAAAAAAAAAAAAAAAAA3'] as $ref) {
            $this->db->insert('payment', $row($ref, 'failed', '-1 hour'));
        }
        $this->db->insert('payment', $row('HT-AAAAAAAAAAAAAAAAAAA4', 'pending', '-3 hours'));
        $levels = $this->levels();
        self::assertSame('danger', $levels['payments']);
        self::assertSame('warning', $levels['payments:pending']);
    }

    public function testDashboardPanelAndBanner(): void
    {
        $this->client->loginUser(static::getContainer()->get('doctrine')->getRepository(AdminUser::class)->find(self::ADMIN));
        $this->client->request('GET', '/');
        self::assertSelectorTextContains('#health', 'Last backup');
        self::assertSelectorTextContains('#health', 'FreeRADIUS is running');
        $this->client->request('GET', '/groups/');
        self::assertSelectorNotExists('#health-banner');

        HealthChecks::$serviceStates['ht-hotspot-chilli'] = 'inactive';
        $this->client->request('GET', '/groups/');
        self::assertSelectorTextContains('#health-banner', 'CoovaChilli is not running');
        self::assertSelectorExists('#health-banner.alert-danger');
    }

    public function testCommandExitCode(): void
    {
        $tester = new CommandTester((new Application(static::$kernel))->find('grase:health'));
        self::assertSame(0, $tester->execute([]));
        self::assertStringContainsString('Last backup', $tester->getDisplay());
        HealthChecks::$disk = ['free' => 5e9, 'total' => 100e9];
        self::assertSame(1, $tester->execute([]));
        self::assertStringContainsString('Disk space is low', $tester->getDisplay());
    }
}
