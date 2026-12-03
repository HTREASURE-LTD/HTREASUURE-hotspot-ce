<?php

namespace App\Tests\Functional;

use App\Alert\EmailAlerts;
use App\Entity\Radmin\User as AdminUser;
use App\Entity\Setting;
use App\Health\HealthChecks;
use App\Mail\SmtpMailer;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Mime\Email;

/**
 * Settings > Email alerts (SMTP replaced by SmtpMailer::$sender, the system by HealthChecks' test hooks)
 */
class AlertsTest extends WebTestCase
{
    private array $savedHooks = [];
    private const ADMIN = 'phpunit-alerts';
    private const BUYER = 'alerts@phpunit.test';
    private const SETTINGS = [Setting::ALERTS_ENABLED, Setting::ALERTS_TO, Setting::ALERTS_SALES_PERCENT, Setting::ALERTS_STATE, Setting::ALERTS_LOG,
        Setting::DAILY_EMAIL_TO, Setting::SMTP_HOST, Setting::SMTP_FROM, Setting::PAYMENTS_ENABLED];

    private KernelBrowser $client;
    private Connection $db;
    private array $saved = [];
    /** @var Email[] */
    private array $sent = [];
    private ?string $sendError = null;
    private string $statusFile;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->db = static::getContainer()->get('doctrine.dbal.default_connection');
        try {
            $this->db->executeQuery('SELECT sms_status FROM payment LIMIT 1');
        } catch (\Throwable $e) {
            self::markTestSkipped('Test database not available: ' . $e->getMessage());
        }
        foreach (self::SETTINGS as $name) {
            $this->saved[$name] = $this->db->fetchOne('SELECT value FROM settings WHERE setting = ?', [$name]);
            $this->db->delete('settings', ['setting' => $name]);
        }
        $this->cleanup();
        $this->db->insert('auth', ['username' => self::ADMIN, 'password' => 'unused', 'role' => 'ROLE_SUPERADMIN']);
        $this->statusFile = sys_get_temp_dir() . '/' . uniqid('alerts-backup', true) . '.json';
        // Put back as found (tests/bootstrap.php sets the default)
        $this->savedHooks = [HealthChecks::$backupStatusFile, HealthChecks::$serviceStates, HealthChecks::$disk];
        HealthChecks::$backupStatusFile = $this->statusFile;
        HealthChecks::$serviceStates = ['ht-hotspot-chilli' => 'active', 'freeradius' => 'active', 'mariadb' => 'active'];
        HealthChecks::$disk = ['free' => 50e9, 'total' => 100e9];
        $this->backup(true);
        $this->sent = [];
        $this->sendError = null;
        SmtpMailer::$sender = function (Email $email): ?string {
            if (null !== $this->sendError) {
                return $this->sendError;
            }
            $this->sent[] = $email;

            return null;
        };
    }

    protected function tearDown(): void
    {
        SmtpMailer::$sender = null;
        [HealthChecks::$backupStatusFile, HealthChecks::$serviceStates, HealthChecks::$disk] = $this->savedHooks;
        @unlink($this->statusFile);
        $this->cleanup();
        foreach ($this->saved as $name => $value) {
            $this->db->delete('settings', ['setting' => $name]);
            if (false !== $value) {
                $this->db->insert('settings', ['setting' => $name, 'value' => $value]);
            }
        }
        parent::tearDown();
    }

    private function cleanup(): void
    {
        $this->db->delete('payment', ['email' => self::BUYER]);
        $this->db->delete('auth', ['username' => self::ADMIN]);
    }

    private function set(string $name, mixed $value): void
    {
        $this->db->delete('settings', ['setting' => $name]);
        $this->db->insert('settings', ['setting' => $name, 'value' => json_encode($value)]);
    }

    private function backup(bool $ok): void
    {
        file_put_contents($this->statusFile, json_encode(['time' => date('c', time() - 7200), 'ok' => $ok, 'message' => $ok ? 'ok' : 'mysqldump: Got error 28']));
    }

    private function configure(): void
    {
        $this->set(Setting::ALERTS_ENABLED, true);
        $this->set(Setting::ALERTS_TO, 'owner@phpunit.test');
        $this->set(Setting::SMTP_HOST, 'smtp.phpunit.test');
        $this->set(Setting::SMTP_FROM, 'hotspot@phpunit.test');
    }

    /** One cron run (a fresh process in real life: forget the settings already loaded) */
    private function cronRun(\DateTimeImmutable $now): array
    {
        static::getContainer()->get('doctrine')->getManager()->clear();

        return static::getContainer()->get(EmailAlerts::class)->run($now);
    }

    private function payment(int $kobo, string $paidAt): void
    {
        $this->db->insert('payment', [
            'reference' => 'HT-' . strtoupper(bin2hex(random_bytes(10))), 'provider' => 'paystack', 'plan_id' => 1, 'plan_name' => 'PHPUnit plan',
            'group_id' => 1, 'amount_kobo' => $kobo, 'currency' => 'NGN', 'email' => self::BUYER, 'status' => 'paid',
            'created_at' => $paidAt, 'paid_at' => $paidAt,
        ]);
    }

    private function login(): void
    {
        $this->client->loginUser(static::getContainer()->get('doctrine')->getRepository(AdminUser::class)->find(self::ADMIN));
    }

    public function testProblemIsEmailedOnceRemindedDailyAndFixed(): void
    {
        $this->configure();
        $now = new \DateTimeImmutable();
        self::assertSame(0, $this->cronRun($now)['new']);
        self::assertCount(0, $this->sent, 'all fine: nothing to say');

        // The backup fails and FreeRADIUS stops: one email with both
        $this->backup(false);
        HealthChecks::$serviceStates['freeradius'] = 'failed';
        $result = $this->cronRun($now);
        self::assertTrue($result['sent']);
        self::assertSame(2, $result['new']);
        self::assertCount(1, $this->sent);
        $mail = $this->sent[0];
        self::assertSame(['owner@phpunit.test'], array_map(static fn ($a) => $a->getAddress(), $mail->getTo()));
        self::assertStringContainsString('FreeRADIUS is not running and 1 more problem', $mail->getSubject());
        self::assertStringContainsString('mysqldump: Got error 28', (string) $mail->getHtmlBody());
        self::assertStringContainsString('The backup failed', (string) $mail->getTextBody());

        // Five minutes later: nothing new, nothing sent
        $this->cronRun($now->modify('+5 minutes'));
        self::assertCount(1, $this->sent);

        // A day later: one reminder
        $result = $this->cronRun($now->modify('+25 hours'));
        self::assertSame(2, $result['reminders']);
        self::assertCount(2, $this->sent);
        self::assertStringContainsString('Still not fixed', (string) $this->sent[1]->getTextBody());

        // FreeRADIUS is back: "fixed", and the backup is still listed as open
        HealthChecks::$serviceStates['freeradius'] = 'active';
        $result = $this->cronRun($now->modify('+26 hours'));
        self::assertSame(1, $result['fixed']);
        self::assertCount(3, $this->sent);
        self::assertStringContainsString('fixed: FreeRADIUS is not running', $this->sent[2]->getSubject());
        self::assertStringContainsString('Also still open', (string) $this->sent[2]->getTextBody());
        self::assertSame(['backup'], array_keys(static::getContainer()->get(EmailAlerts::class)->state()));
    }

    public function testLowDiskWarningThenDangerIsEmailedAgain(): void
    {
        $this->configure();
        $now = new \DateTimeImmutable();
        HealthChecks::$disk = ['free' => 3e9, 'total' => 100e9]; // a warning
        $this->cronRun($now);
        self::assertCount(1, $this->sent);
        self::assertStringContainsString('Disk space is low', $this->sent[0]->getSubject());
        // Worse: emailed straight away, not tomorrow
        HealthChecks::$disk = ['free' => 0.5e9, 'total' => 100e9];
        $this->cronRun($now->modify('+5 minutes'));
        self::assertCount(2, $this->sent);
    }

    public function testFailedSendIsTriedAgainAndLogged(): void
    {
        $this->configure();
        $now = new \DateTimeImmutable();
        HealthChecks::$serviceStates['ht-hotspot-chilli'] = 'inactive';
        $this->sendError = 'Connection refused';
        $command = new CommandTester((new Application(static::$kernel))->find('grase:alerts:run'));
        static::getContainer()->get('doctrine')->getManager()->clear();
        self::assertSame(1, $command->execute([]));
        self::assertStringContainsString('Connection refused', $command->getDisplay());
        self::assertSame([], static::getContainer()->get(EmailAlerts::class)->state());

        $this->sendError = null;
        $this->cronRun($now->modify('+5 minutes'));
        self::assertCount(1, $this->sent);
        $log = static::getContainer()->get(EmailAlerts::class)->log();
        self::assertCount(2, $log);
        self::assertNull($log[0]['error']);
        self::assertSame('Connection refused', $log[1]['error']);
    }

    public function testOffSendsNothingAndForgets(): void
    {
        $this->configure();
        $now = new \DateTimeImmutable();
        HealthChecks::$serviceStates['mariadb'] = 'failed';
        $this->cronRun($now);
        self::assertCount(1, $this->sent);
        $this->set(Setting::ALERTS_ENABLED, false);
        $this->cronRun($now->modify('+30 hours'));
        self::assertCount(1, $this->sent);
        self::assertSame([], static::getContainer()->get(EmailAlerts::class)->state());
    }

    public function testFallsBackToDailyEmailRecipients(): void
    {
        $this->configure();
        $this->set(Setting::ALERTS_TO, '');
        $this->set(Setting::DAILY_EMAIL_TO, 'boss@phpunit.test');
        HealthChecks::$serviceStates['mariadb'] = 'failed';
        $this->cronRun(new \DateTimeImmutable());
        self::assertSame('boss@phpunit.test', $this->sent[0]->getTo()[0]->getAddress());
    }

    public function testLowSalesAgainstTheSameWeekday(): void
    {
        $this->configure();
        // Wednesdays in 2031: ₦5,000 by 14:00 on each of the last 4
        $now = new \DateTimeImmutable('2031-04-23 14:00');
        foreach (['2031-04-16', '2031-04-09', '2031-04-02', '2031-03-26'] as $day) {
            $this->payment(300000, "$day 10:00:00");
            $this->payment(200000, "$day 13:30:00");
            $this->payment(900000, "$day 18:00:00"); // after 14:00: not part of "normal by now"
        }
        $this->payment(100000, '2031-04-23 09:00:00');
        $alerts = static::getContainer()->get(EmailAlerts::class);
        $check = $alerts->salesCheck($now);
        self::assertSame(['today_kobo' => 100000, 'normal_kobo' => 500000, 'weeks' => 4, 'low' => true], $check);

        $this->cronRun($now);
        self::assertCount(1, $this->sent);
        self::assertStringContainsString('Sales are far below normal', $this->sent[0]->getSubject());
        self::assertStringContainsString('₦1,000, against a normal ₦5,000 by 14:00 on a Wednesday', (string) $this->sent[0]->getTextBody());

        // Sales pick up (₦2,000 = 40% of normal): fixed
        $this->payment(100000, '2031-04-23 14:10:00');
        $this->cronRun($now->modify('+15 minutes'));
        self::assertCount(2, $this->sent);
        self::assertStringContainsString('fixed: Sales are far below normal', $this->sent[1]->getSubject());

        // 0 switches it off; too little history gives no "normal"
        $this->set(Setting::ALERTS_SALES_PERCENT, 0);
        static::getContainer()->get('doctrine')->getManager()->clear();
        self::assertNull($alerts->salesCheck($now));
        $this->set(Setting::ALERTS_SALES_PERCENT, 30);
        static::getContainer()->get('doctrine')->getManager()->clear();
        self::assertFalse($alerts->salesCheck(new \DateTimeImmutable('2031-04-23 09:30'))['low'], 'normal by 09:30 is ₦0: no alert');
    }

    public function testSettingsPageAndTest(): void
    {
        $this->login();
        $crawler = $this->client->request('GET', '/settings/alerts');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('#alerts-no-smtp');
        $form = $crawler->filter('#alerts-form')->form();
        $form['enabled']->tick();
        $form['to'] = 'owner@phpunit.test';
        $this->client->submit($form);
        self::assertSelectorTextContains('.alert-danger', 'set up the email server');

        $this->set(Setting::SMTP_HOST, 'smtp.phpunit.test');
        $this->set(Setting::SMTP_FROM, 'hotspot@phpunit.test');
        $form = $this->client->request('GET', '/settings/alerts')->filter('#alerts-form')->form();
        $form['enabled']->tick();
        $form['to'] = 'owner@phpunit.test, not-an-address';
        $this->client->submit($form);
        self::assertSelectorExists('.alert-danger');
        $form['to'] = 'owner@phpunit.test';
        $form['sales'] = '95';
        $this->client->submit($form);
        self::assertSelectorTextContains('.alert-danger', '0 to 90');
        $form['sales'] = '25';
        $this->client->submit($form);
        self::assertResponseRedirects('/settings/alerts');
        self::assertSame('25', $this->db->fetchOne('SELECT value FROM settings WHERE setting = ?', [Setting::ALERTS_SALES_PERCENT]));

        // The page lists what is wrong now
        HealthChecks::$serviceStates['freeradius'] = 'failed';
        $crawler = $this->client->request('GET', '/settings/alerts');
        self::assertSelectorTextContains('#alerts-now', 'FreeRADIUS is not running');

        // Test alert
        $this->client->submit($crawler->filter('#alerts-test')->form());
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-success', 'Test alert sent to owner@phpunit.test');
        self::assertCount(1, $this->sent);
        self::assertStringContainsString('test alert', $this->sent[0]->getSubject());
        self::assertStringContainsString('FreeRADIUS is not running', (string) $this->sent[0]->getTextBody());
        self::assertSelectorTextContains('#alerts-log', 'test alert');
    }

    public function testSuperadminsOnly(): void
    {
        $this->db->update('auth', ['role' => 'ROLE_ADMIN'], ['username' => self::ADMIN]);
        $this->login();
        $this->client->request('GET', '/settings/alerts');
        self::assertResponseStatusCodeSame(403);
    }
}
