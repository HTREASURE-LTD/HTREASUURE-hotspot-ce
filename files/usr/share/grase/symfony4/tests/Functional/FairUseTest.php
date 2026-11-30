<?php

namespace App\Tests\Functional;

use App\Entity\Radmin\User as AdminUser;
use App\Entity\Setting;
use App\Network\ChilliControl;
use App\Network\FairUse;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Fair use: slowing heavy users and restoring their speed (CoovaChilli replaced by ChilliControl::$runner)
 */
class FairUseTest extends WebTestCase
{
    private const SUPER = 'phpunit-fu-super';
    private const ADMIN = 'phpunit-fu-admin';
    private const USER = 'phpunitfu1';
    private const SID = 'phpunit-fu-0001';

    private KernelBrowser $client;
    private Connection $db;
    private mixed $saved = false;
    /** @var array<string, int> session id => bytes; a session missing here has logged out */
    private array $sessions = [];
    /** @var list<array<string>> chilli_query update calls */
    private array $updates = [];

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->db = static::getContainer()->get('doctrine.dbal.default_connection');
        try {
            $this->db->executeQuery('SELECT 1 FROM fair_use_event LIMIT 1');
        } catch (\Throwable $e) {
            self::markTestSkipped('Test database not available: ' . $e->getMessage());
        }
        $this->saved = $this->db->fetchOne('SELECT value FROM settings WHERE setting = ?', [Setting::FAIR_USE]);
        $this->cleanup();
        $this->db->insert('auth', ['username' => self::SUPER, 'password' => 'unused', 'role' => 'ROLE_SUPERADMIN']);
        $this->db->insert('auth', ['username' => self::ADMIN, 'password' => 'unused', 'role' => 'ROLE_ADMIN']);
        // The voucher's own plan speed (what is put back)
        $this->db->insert('users', ['username' => self::USER, 'comment' => 'fair use test']);
        $this->db->insert('radreply', ['UserName' => self::USER, 'Attribute' => 'WISPr-Bandwidth-Max-Down', 'op' => ':=', 'Value' => '2000000']);
        $this->db->insert('radreply', ['UserName' => self::USER, 'Attribute' => 'WISPr-Bandwidth-Max-Up', 'op' => ':=', 'Value' => '512000']);
        $this->sessions = [self::SID => 0];
        $this->updates = [];
        ChilliControl::$runner = function (array $args): array {
            if (['-json', 'list'] === $args) {
                $list = [];
                foreach ($this->sessions as $sid => $bytes) {
                    $list[] = ['clientState' => 1, 'ipAddress' => '10.1.0.50', 'macAddress' => 'AA-BB-CC-00-11-50',
                        'session' => ['sessionId' => $sid, 'userName' => self::USER, 'sessionTimeout' => 3600, 'idleTimeout' => 600, 'maxTotalOctets' => 2147483648],
                        'accounting' => ['inputOctets' => intdiv($bytes, 4), 'outputOctets' => $bytes - intdiv($bytes, 4), 'inputGigawords' => 0, 'outputGigawords' => 0]];
                }
                // An anonymous device is never counted
                $list[] = ['clientState' => 0, 'ipAddress' => '10.1.0.51', 'macAddress' => 'AA-BB-CC-00-11-51'];

                return [0, json_encode(['sessions' => $list])];
            }
            $this->updates[] = $args;

            return [0, ''];
        };
    }

    protected function tearDown(): void
    {
        ChilliControl::$runner = null;
        FairUse::$wanBytes = null;
        $this->cleanup();
        if (false !== $this->saved) {
            $this->db->insert('settings', ['setting' => Setting::FAIR_USE, 'value' => $this->saved]);
        }
        parent::tearDown();
    }

    private function cleanup(): void
    {
        $this->db->executeStatement('DELETE FROM auth WHERE username IN (?, ?)', [self::SUPER, self::ADMIN]);
        $this->db->delete('radreply', ['UserName' => self::USER]);
        $this->db->delete('users', ['username' => self::USER]);
        $this->db->executeStatement('DELETE FROM fair_use_event WHERE username = ?', [self::USER]);
        $this->db->executeStatement("DELETE FROM fair_use_sample WHERE session_id LIKE 'phpunit-fu-%' OR session_id = '#wan'");
        $this->db->delete('settings', ['setting' => Setting::FAIR_USE]);
    }

    private function fairUse(array $config = []): FairUse
    {
        $fairUse = static::getContainer()->get(FairUse::class);
        $fairUse->save($config + ['enabled' => true, 'mb_per_hour' => 500, 'slow_down_kbps' => 512, 'slow_up_kbps' => 256, 'slow_minutes' => 30]);

        return $fairUse;
    }

    public function testHeavyUserIsSlowedThenRestored(): void
    {
        $fairUse = $this->fairUse();
        $t0 = new \DateTimeImmutable('2026-12-01 10:00');
        $fairUse->run($t0);
        $this->sessions[self::SID] = 400 * 1048576;
        self::assertSame(0, $fairUse->run($t0->modify('+10 minutes'))['slowed'], '400 MB is under the allowance');

        $this->sessions[self::SID] = 650 * 1048576;
        self::assertSame(1, $fairUse->run($t0->modify('+20 minutes'))['slowed']);
        // Slowed, with the session's other limits sent back unchanged
        self::assertSame(['update', 'ip', '10.1.0.50', 'sessiontimeout', '3600', 'idletimeout', '600', 'interiminterval', '60',
            'maxbwdown', '512000', 'maxbwup', '256000', 'maxoctets', '2147483648'], $this->updates[0]);
        self::assertCount(1, $fairUse->active());
        self::assertSame(650 * 1048576, (int) $fairUse->active()[0]['used_bytes']);

        // Still slowed: no second slowdown
        $this->sessions[self::SID] = 700 * 1048576;
        $fairUse->run($t0->modify('+30 minutes'));
        self::assertCount(1, $this->updates);

        // Time up: the voucher's own speed comes back
        self::assertSame(1, $fairUse->run($t0->modify('+51 minutes'))['restored']);
        self::assertSame(['maxbwdown', '2000000', 'maxbwup', '512000'], array_slice($this->updates[1], 9, 4));
        self::assertSame([], $fairUse->active());
        self::assertSame('time_up', $this->db->fetchOne('SELECT restore_reason FROM fair_use_event WHERE username = ?', [self::USER]));

        // A fresh allowance from then on: 400 MB more is fine, 600 MB more is not
        $this->sessions[self::SID] = 1100 * 1048576;
        self::assertSame(0, $fairUse->run($t0->modify('+55 minutes'))['slowed']);
        $this->sessions[self::SID] = 1300 * 1048576;
        self::assertSame(1, $fairUse->run($t0->modify('+60 minutes'))['slowed']);
    }

    public function testOnlyTheLastHourCounts(): void
    {
        $fairUse = $this->fairUse();
        $t0 = new \DateTimeImmutable('2026-12-01 10:00');
        $fairUse->run($t0);
        $this->sessions[self::SID] = 450 * 1048576;
        $fairUse->run($t0->modify('+30 minutes'));
        // 900 MB in all, but only 450 MB in the last hour
        $this->sessions[self::SID] = 900 * 1048576;
        self::assertSame(0, $fairUse->run($t0->modify('+90 minutes'))['slowed']);
    }

    public function testLogoutAndSwitchingOff(): void
    {
        $fairUse = $this->fairUse(['mb_per_hour' => 10]);
        $t0 = new \DateTimeImmutable('2026-12-01 10:00');
        $this->sessions[self::SID] = 50 * 1048576;
        self::assertSame(1, $fairUse->run($t0)['slowed']);
        unset($this->sessions[self::SID]);
        $fairUse->run($t0->modify('+1 minute'));
        self::assertSame('ended', $this->db->fetchOne('SELECT restore_reason FROM fair_use_event WHERE username = ?', [self::USER]));

        $this->sessions['phpunit-fu-0002'] = 50 * 1048576;
        $fairUse->run($t0->modify('+2 minutes'));
        self::assertCount(1, $fairUse->active());
        $fairUse->save(['enabled' => false] + $fairUse->config());
        self::assertSame(1, $fairUse->run($t0->modify('+3 minutes'))['restored']);
        self::assertSame([], $fairUse->active());
    }

    public function testOnlyWhenTheLineIsBusy(): void
    {
        $fairUse = $this->fairUse(['mb_per_hour' => 10, 'when' => 'busy', 'line_mbps' => 10, 'busy_percent' => 80]);
        $wan = 0;
        FairUse::$wanBytes = function () use (&$wan): int {
            return $wan;
        };
        $t0 = new \DateTimeImmutable('2026-12-01 10:00');
        $this->sessions[self::SID] = 50 * 1048576;
        self::assertFalse($fairUse->run($t0)['busy'], 'no earlier reading yet');
        $wan += 30 * 1000000;              // 30 MB in a minute = 4 Mbps of 10: quiet
        self::assertFalse($fairUse->run($t0->modify('+1 minute'))['busy']);
        self::assertSame([], $fairUse->active());
        $wan += 75 * 1000000;              // 75 MB in a minute = 10 Mbps: busy
        $stats = $fairUse->run($t0->modify('+2 minutes'));
        self::assertTrue($stats['busy']);
        self::assertSame(1, $stats['slowed']);
    }

    public function testSettingsPageAndRestoreNow(): void
    {
        $this->client->loginUser(static::getContainer()->get('doctrine')->getRepository(AdminUser::class)->find(self::SUPER));
        $form = $this->client->request('GET', '/settings/fair-use')->filter('#fair-use-form')->form();
        $form['enabled']->tick();
        $form['mb_per_hour'] = '10';
        $form['when']->select('always');
        $this->client->submit($form);
        self::assertResponseRedirects('/settings/fair-use');
        self::assertSame(10, static::getContainer()->get(FairUse::class)->config()['mb_per_hour']);

        $this->sessions[self::SID] = 50 * 1048576;
        static::getContainer()->get(FairUse::class)->run();
        $crawler = $this->client->request('GET', '/settings/fair-use');
        self::assertSelectorTextContains('#fair-use-active', self::USER);
        $this->client->submit($crawler->filter('#fair-use-active form')->form());
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-success', 'Speed restored');
        self::assertSame('by_admin', $this->db->fetchOne('SELECT restore_reason FROM fair_use_event WHERE username = ?', [self::USER]));
    }

    public function testOnlySuperAdmins(): void
    {
        $this->client->loginUser(static::getContainer()->get('doctrine')->getRepository(AdminUser::class)->find(self::ADMIN));
        $this->client->request('GET', '/settings/fair-use');
        self::assertResponseStatusCodeSame(403);
    }
}
