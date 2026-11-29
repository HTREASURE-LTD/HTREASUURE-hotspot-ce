<?php

namespace App\Tests\Functional;

use App\Entity\Radmin\User as AdminUser;
use App\Entity\Setting;
use App\Mail\SmtpMailer;
use App\Report\DailyEmail;
use App\Util\OpeningHours;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Mime\Email;

/**
 * Settings > Daily email and the daily sales summary (SMTP replaced by SmtpMailer::$sender)
 */
class DailyEmailTest extends WebTestCase
{
    private const ADMIN = 'phpunit-daily-email';
    private const BUYER = 'daily@phpunit.test';
    private const PASSWORD = 'phpunit-smtp-Secret-77';
    private const SETTINGS = [Setting::DAILY_EMAIL_ENABLED, Setting::DAILY_EMAIL_TO, Setting::DAILY_EMAIL_TIME, Setting::DAILY_EMAIL_LAST_SENT,
        Setting::SMTP_HOST, Setting::SMTP_PORT, Setting::SMTP_SECURITY, Setting::SMTP_USER, Setting::SMTP_PASSWORD, Setting::SMTP_FROM];

    private KernelBrowser $client;
    private Connection $db;
    private array $saved = [];
    /** @var Email[] */
    private array $sent = [];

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
        $this->sent = [];
        SmtpMailer::$sender = function (Email $email): ?string {
            $this->sent[] = $email;

            return null;
        };
    }

    protected function tearDown(): void
    {
        SmtpMailer::$sender = null;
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

    private function configure(string $time = '21:00'): void
    {
        $this->set(Setting::DAILY_EMAIL_ENABLED, true);
        $this->set(Setting::DAILY_EMAIL_TO, 'owner@phpunit.test, manager@phpunit.test');
        $this->set(Setting::DAILY_EMAIL_TIME, $time);
        $this->set(Setting::SMTP_HOST, 'smtp.phpunit.test');
        $this->set(Setting::SMTP_FROM, 'hotspot@phpunit.test');
    }

    private function payment(string $plan, int $kobo, string $status, string $paidAt, ?string $topup = null, ?string $sms = null): void
    {
        $this->db->insert('payment', [
            'reference' => 'HT-' . strtoupper(bin2hex(random_bytes(10))), 'provider' => 'paystack', 'plan_id' => 1, 'plan_name' => $plan,
            'group_id' => 1, 'amount_kobo' => $kobo, 'currency' => 'NGN', 'email' => self::BUYER, 'status' => $status,
            'created_at' => $paidAt, 'paid_at' => 'paid' === $status ? $paidAt : null, 'topup_username' => $topup, 'sms_status' => $sms,
        ]);
    }

    /** One cron run (a fresh process in real life: forget the settings already loaded) */
    private function cronRun(CommandTester $command): void
    {
        static::getContainer()->get('doctrine')->getManager()->clear();
        $command->execute([]);
    }

    private function login(): void
    {
        $this->client->loginUser(static::getContainer()->get('doctrine')->getRepository(AdminUser::class)->find(self::ADMIN));
    }

    public function testSummaryCountsTheDaysSales(): void
    {
        $day = new \DateTimeImmutable('2031-03-14 10:00');
        $this->payment('PHPUnit 1 hour', 20000, 'paid', '2031-03-14 09:00:00');
        $this->payment('PHPUnit 1 hour', 20000, 'paid', '2031-03-14 18:30:00', null, 'failed');
        $this->payment('PHPUnit Weekend', 100000, 'paid', '2031-03-14 12:00:00', 'kxuea', 'sent');
        $this->payment('PHPUnit 1 hour', 20000, 'failed', '2031-03-14 13:00:00');
        $this->payment('PHPUnit 1 hour', 20000, 'paid', '2031-03-13 23:59:00');   // the day before
        $this->payment('PHPUnit 1 hour', 20000, 'paid', '2031-03-15 00:00:00');   // the day after

        $s = static::getContainer()->get(\App\Report\DailySummary::class)->forDay($day);
        self::assertSame(['count' => 3, 'total_kobo' => 140000, 'topups' => 1, 'failed' => 1], $s['sales']);
        self::assertSame([['plan' => 'PHPUnit Weekend', 'count' => 1, 'total_kobo' => 100000], ['plan' => 'PHPUnit 1 hour', 'count' => 2, 'total_kobo' => 40000]], $s['plans']);
        self::assertSame(20000, $s['previous_total_kobo']);
        self::assertSame(['sent' => 1, 'failed' => 1], $s['sms']);

        $mail = static::getContainer()->get(DailyEmail::class)->render($day);
        self::assertStringContainsString('₦1,400 sales on Fri 14 Mar', $mail['subject']);
        self::assertStringContainsString('3 payments', $mail['html']);
        self::assertStringContainsString('1 top-up', $mail['html']);
        self::assertStringContainsString('PHPUnit Weekend', $mail['html']);
        self::assertStringContainsString('1 voucher SMS was not sent', $mail['html']);
        self::assertStringContainsString('N1,400', $mail['text']);
    }

    public function testCronSendsOnceAtTheTime(): void
    {
        $now = OpeningHours::serverNow();
        $this->configure('23:59');
        $command = new CommandTester((new Application(static::$kernel))->find('grase:daily-email:send'));
        if ($now->format('H:i') < '23:59') {
            $this->cronRun($command);
            self::assertSame([], $this->sent, 'not before the time');
        }

        $this->set(Setting::DAILY_EMAIL_TIME, '00:00');
        $this->cronRun($command);
        self::assertSame(0, $command->getStatusCode());
        self::assertCount(1, $this->sent);
        self::assertSame(['owner@phpunit.test', 'manager@phpunit.test'], array_map(fn ($a) => $a->getAddress(), $this->sent[0]->getTo()));
        self::assertSame('hotspot@phpunit.test', $this->sent[0]->getFrom()[0]->getAddress());
        self::assertSame($now->format('Y-m-d'), json_decode((string) $this->db->fetchOne('SELECT value FROM settings WHERE setting = ?', [Setting::DAILY_EMAIL_LAST_SENT])));

        $this->cronRun($command);
        self::assertCount(1, $this->sent, 'once a day');

        // Off: nothing
        $this->set(Setting::DAILY_EMAIL_LAST_SENT, '2000-01-01');
        $this->set(Setting::DAILY_EMAIL_ENABLED, false);
        $this->cronRun($command);
        self::assertCount(1, $this->sent);
    }

    public function testFailedSendIsRetriedNextRun(): void
    {
        $this->configure('00:00');
        SmtpMailer::$sender = fn () => 'Connection refused';
        $command = new CommandTester((new Application(static::$kernel))->find('grase:daily-email:send'));
        $this->cronRun($command);
        self::assertSame(1, $command->getStatusCode());
        self::assertFalse($this->db->fetchOne('SELECT value FROM settings WHERE setting = ?', [Setting::DAILY_EMAIL_LAST_SENT]));
    }

    public function testSettingsPasswordIsWriteOnlyAndSendNow(): void
    {
        $this->login();
        $crawler = $this->client->request('GET', '/settings/daily-email');
        self::assertResponseIsSuccessful();
        $form = $crawler->filter('#daily-email-form')->form();
        $form['enabled']->tick();
        $form['to'] = 'Owner@PHPUnit.test; manager@phpunit.test';
        $form['time'] = '20:30';
        $form['host'] = 'smtp.gmail.com';
        $form['security']->select('tls');
        $form['port'] = '587';
        $form['user'] = 'owner@phpunit.test';
        $form['password'] = self::PASSWORD;
        $form['from'] = 'owner@phpunit.test';
        $this->client->submit($form);
        self::assertResponseRedirects('/settings/daily-email');
        self::assertSame(json_encode(self::PASSWORD), $this->db->fetchOne('SELECT value FROM settings WHERE setting = ?', [Setting::SMTP_PASSWORD]));
        self::assertSame(json_encode('owner@phpunit.test, manager@phpunit.test'), $this->db->fetchOne('SELECT value FROM settings WHERE setting = ?', [Setting::DAILY_EMAIL_TO]));

        $crawler = $this->client->request('GET', '/settings/daily-email');
        self::assertStringNotContainsString(self::PASSWORD, (string) $this->client->getResponse()->getContent());
        // Saving again with the password empty keeps it
        $this->client->submit($crawler->filter('#daily-email-form')->form());
        self::assertSame(json_encode(self::PASSWORD), $this->db->fetchOne('SELECT value FROM settings WHERE setting = ?', [Setting::SMTP_PASSWORD]));

        // Send now
        $this->client->submit($this->client->request('GET', '/settings/daily-email')->filter('#daily-email-test')->form());
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-success', 'owner@phpunit.test, manager@phpunit.test');
        self::assertCount(1, $this->sent);
        self::assertFalse($this->db->fetchOne('SELECT value FROM settings WHERE setting = ?', [Setting::DAILY_EMAIL_LAST_SENT]), 'a test is not the day\'s email');

        // Preview
        $this->client->request('GET', '/settings/daily-email/preview');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Daily sales', (string) $this->client->getResponse()->getContent());

        self::assertSame(0, (int) $this->db->fetchOne('SELECT COUNT(*) FROM audit_log WHERE context LIKE ?', ['%' . self::PASSWORD . '%']));
        $this->client->request('GET', '/settings/advanced/data');
        self::assertStringNotContainsString(self::PASSWORD, (string) $this->client->getResponse()->getContent());
    }

    public function testValidation(): void
    {
        $this->login();
        $form = $this->client->request('GET', '/settings/daily-email')->filter('#daily-email-form')->form();
        $form['enabled']->tick();
        $form['to'] = 'owner@phpunit.test, not-an-address';
        $form['host'] = 'https://smtp.gmail.com/';
        $this->client->submit($form);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('#main, body', 'not an email address');
        self::assertSelectorTextContains('body', 'server\'s name only');
        self::assertFalse($this->db->fetchOne('SELECT value FROM settings WHERE setting = ?', [Setting::DAILY_EMAIL_ENABLED]));
    }

    public function testRecipients(): void
    {
        self::assertSame(['a@x.ng', 'b@y.com'], DailyEmail::parseRecipients(" A@x.ng,b@y.com;\na@x.ng "));
        self::assertSame([], DailyEmail::parseRecipients(''));
        self::assertNull(DailyEmail::parseRecipients('a@x.ng, nope'));
        self::assertTrue(SmtpMailer::validHost('smtp.gmail.com'));
        self::assertTrue(SmtpMailer::validHost('192.0.2.10'));
        self::assertFalse(SmtpMailer::validHost('smtp.gmail.com:587'));
    }
}
