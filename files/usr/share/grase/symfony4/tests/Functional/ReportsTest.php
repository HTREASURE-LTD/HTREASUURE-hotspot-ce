<?php

namespace App\Tests\Functional;

use App\Entity\Radmin\User as AdminUser;
use App\Util\UsageReports;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Usage reports built from radacct
 */
class ReportsTest extends WebTestCase
{
    private const ADMIN = 'phpunit-reports';
    private const USER_A = 'phpunit-rep-a';
    private const USER_B = 'phpunit-rep-b';
    private const MIB = 1048576;

    private KernelBrowser $client;
    private Connection $db;
    private UsageReports $reports;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->db = static::getContainer()->get('doctrine.dbal.default_connection');
        try {
            $this->db->executeQuery('SELECT 1 FROM radacct LIMIT 1');
        } catch (\Throwable $e) {
            self::markTestSkipped('Test database not available: ' . $e->getMessage());
        }
        $this->reports = static::getContainer()->get(UsageReports::class);
        $this->cleanup();
        $this->db->insert('auth', ['username' => self::ADMIN, 'password' => 'unused', 'role' => 'ROLE_SUPERADMIN']);
    }

    protected function tearDown(): void
    {
        $this->cleanup();
        parent::tearDown();
    }

    private function cleanup(): void
    {
        $this->db->executeStatement('DELETE FROM radacct WHERE UserName LIKE ?', ['phpunit-rep-%']);
        $this->db->delete('auth', ['username' => self::ADMIN]);
    }

    private function session(string $user, string $start, int $downMiB, int $upMiB, int $seconds, string $mac = '00-11-22-33-44-55'): void
    {
        $this->db->insert('radacct', [
            'AcctSessionId' => substr(md5(uniqid('', true)), 0, 16), 'AcctUniqueId' => md5(uniqid('', true)),
            'UserName' => $user, 'NASIPAddress' => '127.0.0.1', 'AcctStartTime' => $start,
            // CoovaChilli counts from the customer's side: input = downloaded, output = uploaded
            'AcctSessionTime' => $seconds, 'AcctInputOctets' => $downMiB * self::MIB, 'AcctOutputOctets' => $upMiB * self::MIB,
            'CalledStationId' => '', 'CallingStationId' => $mac, 'FramedIPAddress' => '10.1.0.9',
        ]);
    }

    private function seed(): void
    {
        $today = new \DateTimeImmutable('today');
        $this->session(self::USER_A, $today->setTime(9, 15)->format('Y-m-d H:i:s'), 300, 20, 1800, 'AA-AA-AA-AA-AA-01');
        $this->session(self::USER_A, $today->modify('-1 day')->setTime(9, 40)->format('Y-m-d H:i:s'), 100, 10, 600, 'AA-AA-AA-AA-AA-01');
        $this->session(self::USER_B, $today->modify('-1 day')->setTime(18, 5)->format('Y-m-d H:i:s'), 50, 5, 1200, 'AA-AA-AA-AA-AA-02');
        // Outside a 7 day range, inside 30 days
        $this->session(self::USER_B, $today->modify('-10 days')->setTime(12, 0)->format('Y-m-d H:i:s'), 1000, 0, 60, 'AA-AA-AA-AA-AA-02');
    }

    private function countSeeded(\DateTimeImmutable $from): int
    {
        return (int) $this->db->fetchOne(
            'SELECT COUNT(*) FROM radacct WHERE UserName LIKE ? AND AcctStartTime >= ?',
            ['phpunit-rep-%', $from->format('Y-m-d H:i:s')]
        );
    }

    public function testRangeIsLimitedToKnownValues(): void
    {
        self::assertSame(30, UsageReports::normaliseRange(0));
        self::assertSame(30, UsageReports::normaliseRange(3650));
        self::assertSame(7, UsageReports::normaliseRange(7));
        $from = $this->reports->rangeStart(7, new \DateTimeImmutable('2026-11-28 15:00'));
        self::assertSame('2026-11-22 00:00:00', $from->format('Y-m-d H:i:s'));
    }

    public function testTotalsDailyAndHourly(): void
    {
        $from = $this->reports->rangeStart(7);
        $before = $this->reports->totals($from);
        $hourlyBefore = $this->reports->hourly($from);
        $this->seed();
        $after = $this->reports->totals($from);

        self::assertSame(3, $after['sessions'] - $before['sessions'], 'the 10 day old session is outside 7 days');
        self::assertSame(450 * self::MIB, $after['download'] - $before['download']);
        self::assertSame(35 * self::MIB, $after['upload'] - $before['upload']);

        $daily = $this->reports->daily($from, 7);
        self::assertCount(7, $daily, 'days without sessions are included');
        self::assertSame($from->format('Y-m-d'), $daily[0]['day']);
        self::assertSame((new \DateTimeImmutable('today'))->format('Y-m-d'), $daily[6]['day']);
        self::assertGreaterThanOrEqual(300 * self::MIB, $daily[6]['download']);
        self::assertGreaterThanOrEqual(2, $daily[5]['sessions']);

        $hourly = $this->reports->hourly($from);
        self::assertCount(24, $hourly);
        self::assertSame(2, $hourly[9] - $hourlyBefore[9]);
        self::assertSame(1, $hourly[18] - $hourlyBefore[18]);

        // 30 days counts the old session too; compare with a 30 day baseline taken now minus what was seeded
        self::assertSame(4, $this->countSeeded($this->reports->rangeStart(30)));
    }

    public function testDataTodayCountsOnlyToday(): void
    {
        $today = new \DateTimeImmutable('today');
        $before = $this->reports->dataToday($today);
        $at = static fn (string $modify) => $today->modify($modify)->format('Y-m-d H:i:s');
        $row = function (string $user, string $start, ?string $stop, ?string $update, int $mib): void {
            $this->db->insert('radacct', [
                'AcctSessionId' => substr(md5(uniqid('', true)), 0, 16), 'AcctUniqueId' => md5(uniqid('', true)),
                'UserName' => $user, 'NASIPAddress' => '127.0.0.1', 'AcctStartTime' => $start, 'AcctStopTime' => $stop,
                'acctupdatetime' => $update, 'AcctInputOctets' => $mib * self::MIB, 'AcctOutputOctets' => 0,
                'CalledStationId' => '', 'CallingStationId' => '', 'FramedIPAddress' => '10.1.0.9',
            ]);
        };
        // Today, finished: all of it
        $row(self::USER_A, $at('+9 hours'), $at('+10 hours'), null, 100);
        // Yesterday 23:00 to today 01:00: half of it
        $row(self::USER_A, $at('-1 hour'), $at('+1 hour'), null, 200);
        // Finished yesterday: none
        $row(self::USER_B, $at('-5 hours'), $at('-4 hours'), null, 500);
        // Left open three days ago, last update then (gateway restarted): none
        $row(self::USER_B, $at('-3 days'), null, $at('-3 days +10 minutes'), 700);
        // Still running since yesterday 22:00, last update today 02:00: half of it
        $row(self::USER_B, $at('-2 hours'), null, $at('+2 hours'), 40);

        self::assertSame((100 + 100 + 20) * self::MIB, $this->reports->dataToday($today) - $before);
    }

    public function testTopUsersAreOrderedByData(): void
    {
        $this->seed();
        $top = array_values(array_filter(
            $this->reports->topUsers($this->reports->rangeStart(30), 50),
            static fn (array $u) => str_starts_with($u['username'], 'phpunit-rep-')
        ));
        self::assertSame([self::USER_B, self::USER_A], array_column($top, 'username'), 'B has 1055 MiB, A has 430 MiB');
        self::assertSame(2, (int) $top[1]['sessions']);
        self::assertSame(430 * self::MIB, (int) $top[1]['total']);
    }

    public function testPageNeedsAdmin(): void
    {
        $this->client->request('GET', '/reports');
        self::assertResponseRedirects();
        $this->client->request('GET', '/reports.csv');
        self::assertResponseRedirects();
    }

    public function testPageShowsChartsAndTables(): void
    {
        $this->seed();
        $this->client->loginUser(static::getContainer()->get('doctrine')->getRepository(AdminUser::class)->find(self::ADMIN));
        $crawler = $this->client->request('GET', '/reports?days=7');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('canvas#chart-daily');
        self::assertSelectorExists('canvas#chart-hourly');
        self::assertSelectorExists('a.btn-primary[aria-current="page"][href$="days=7"]');
        self::assertSelectorTextContains('table', self::USER_A);
        self::assertStringContainsString('build/reports.', $this->client->getResponse()->getContent());

        $data = json_decode($crawler->filter('#report-data')->text(), true);
        self::assertCount(7, $data['days']);
        self::assertCount(24, $data['hourly']);
        self::assertSame('Download', $data['labels']['download']);
    }

    public function testDailyCsv(): void
    {
        $this->client->loginUser(static::getContainer()->get('doctrine')->getRepository(AdminUser::class)->find(self::ADMIN));
        $this->client->request('GET', '/reports.csv?days=7');
        self::assertResponseIsSuccessful();
        self::assertStringStartsWith('text/csv', $this->client->getResponse()->headers->get('Content-Type'));
        self::assertMatchesRegularExpression('/filename="usage-\d{4}-\d{2}-\d{2}-to-\d{4}-\d{2}-\d{2}\.csv"/', $this->client->getResponse()->headers->get('Content-Disposition'));
        $lines = array_values(array_filter(explode("\n", $this->client->getInternalResponse()->getContent())));
        self::assertSame('date,sessions,users,download_bytes,upload_bytes,session_seconds', $lines[0]);
        self::assertCount(8, $lines);
    }
}
