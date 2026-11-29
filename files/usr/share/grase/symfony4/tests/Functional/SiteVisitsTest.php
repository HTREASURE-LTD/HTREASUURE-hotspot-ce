<?php

namespace App\Tests\Functional;

use App\Entity\Radmin\User as AdminUser;
use App\Entity\Setting;
use App\Network\SiteVisits;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Sessions > Site visits, fed from dnsmasq's query log
 */
class SiteVisitsTest extends WebTestCase
{
    private const SUPER = 'phpunit-sv-super';
    private const ADMIN = 'phpunit-sv-admin';
    private const CASHIER = 'phpunit-sv-cashier';
    private const PORTAL_URL = '/uam?res=notyet&challenge=00112233445566778899aabbccddeeff&uamip=10.1.0.1&uamport=3990';

    private KernelBrowser $client;
    private Connection $db;
    private \DateTimeImmutable $now;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->db = static::getContainer()->get('doctrine.dbal.default_connection');
        try {
            $this->db->executeQuery('SELECT 1 FROM site_visit LIMIT 1');
        } catch (\Throwable $e) {
            self::markTestSkipped('Test database not available: ' . $e->getMessage());
        }
        $this->cleanup();
        foreach ([self::SUPER => 'ROLE_SUPERADMIN', self::ADMIN => 'ROLE_ADMIN', self::CASHIER => 'ROLE_CASHIER'] as $user => $role) {
            $this->db->insert('auth', ['username' => $user, 'password' => 'unused', 'role' => $role]);
        }
        $this->now = new \DateTimeImmutable((string) $this->db->fetchOne('SELECT NOW()'));
    }

    protected function tearDown(): void
    {
        $this->cleanup();
        parent::tearDown();
    }

    private function cleanup(): void
    {
        $this->db->executeStatement('DELETE FROM auth WHERE username IN (?, ?, ?)', [self::SUPER, self::ADMIN, self::CASHIER]);
        $this->db->executeStatement("DELETE FROM site_visit WHERE username LIKE 'phpunit-sv-%'");
        $this->db->executeStatement("DELETE FROM radacct WHERE UserName LIKE 'phpunit-sv-%'");
        $this->db->executeStatement('DELETE FROM settings WHERE setting IN (?, ?)', [Setting::SITE_VISITS_ENABLED, Setting::SITE_VISITS_DAYS]);
    }

    private function session(string $user, string $ip, string $mac, string $start, ?string $stop = null): void
    {
        $this->db->insert('radacct', [
            'AcctSessionId' => substr(md5(uniqid('', true)), 0, 16), 'AcctUniqueId' => md5(uniqid('', true)),
            'UserName' => $user, 'NASIPAddress' => '127.0.0.1', 'AcctStartTime' => $start, 'AcctStopTime' => $stop,
            'CalledStationId' => '', 'CallingStationId' => $mac, 'FramedIPAddress' => $ip,
        ]);
    }

    private function line(string $ago, string $domain, string $ip, string $type = 'A'): string
    {
        return $this->now->modify($ago)->format('M j H:i:s') . " dnsmasq[42]: 7 $ip/5353 query[$type] $domain from $ip";
    }

    private function at(string $ago): string
    {
        return $this->now->modify($ago)->format('Y-m-d H:i:s');
    }

    private function import(array $lines): array
    {
        return static::getContainer()->get(SiteVisits::class)->import($lines, $this->now);
    }

    private function login(string $user): void
    {
        $this->client->loginUser(static::getContainer()->get('doctrine')->getRepository(AdminUser::class)->find($user));
    }

    public function testQueriesAreMatchedToTheLoggedInVoucher(): void
    {
        // 10.99.0.2 was phpunit-sv-ada until 20 minutes ago, then phpunit-sv-ben
        $this->session('phpunit-sv-ada', '10.99.0.2', 'aa:bb:cc:00:00:01', $this->at('-2 hours'), $this->at('-20 minutes'));
        $this->session('phpunit-sv-ben', '10.99.0.2', 'AA-BB-CC-00-00-02', $this->at('-15 minutes'));

        $stats = $this->import([
            $this->line('-30 minutes', 'www.facebook.com', '10.99.0.2'),
            $this->line('-29 minutes', 'www.facebook.com', '10.99.0.2', 'AAAA'),
            $this->line('-10 minutes', 'www.jumia.com.ng', '10.99.0.2'),
            $this->line('-18 minutes', 'between.example.com', '10.99.0.2'), // nobody logged in
            $this->line('-5 minutes', 'not-logged-in.example.com', '10.99.0.3'),
            $this->line('-5 minutes', '2.0.99.10.in-addr.arpa', '10.99.0.2', 'PTR'),
            'Nov 29 16:06:48 dnsmasq[42]: 7 10.99.0.2/5353 reply www.facebook.com is 157.240.1.35',
        ]);

        self::assertSame(['lines' => 7, 'recorded' => 3, 'anonymous' => 2], $stats);
        $rows = $this->db->fetchAllAssociative("SELECT username, mac, domain, hits FROM site_visit WHERE username LIKE 'phpunit-sv-%' ORDER BY username, domain");
        self::assertSame([
            ['username' => 'phpunit-sv-ada', 'mac' => 'AA-BB-CC-00-00-01', 'domain' => 'www.facebook.com', 'hits' => 2],
            ['username' => 'phpunit-sv-ben', 'mac' => 'AA-BB-CC-00-00-02', 'domain' => 'www.jumia.com.ng', 'hits' => 1],
        ], array_map(static fn ($r) => ['username' => $r['username'], 'mac' => $r['mac'], 'domain' => $r['domain'], 'hits' => (int) $r['hits']], $rows));
    }

    public function testNothingIsRecordedWhenSwitchedOff(): void
    {
        $this->db->insert('settings', ['setting' => Setting::SITE_VISITS_ENABLED, 'value' => json_encode(false)]);
        $this->session('phpunit-sv-ada', '10.99.0.2', 'AA-BB-CC-00-00-01', $this->at('-1 hour'));
        self::assertSame(0, $this->import([$this->line('-1 minute', 'example.com', '10.99.0.2')])['recorded']);

        // ... and the portal no longer says it records
        $this->client->request('GET', self::PORTAL_URL);
        self::assertSelectorNotExists('#site-visits-notice');
    }

    public function testOldVisitsArePurged(): void
    {
        $this->db->insert('settings', ['setting' => Setting::SITE_VISITS_DAYS, 'value' => json_encode(30)]);
        foreach (['-40 days' => 'old.example.com', '-2 days' => 'recent.example.com'] as $ago => $domain) {
            $t = $this->at($ago);
            $this->db->insert('site_visit', ['username' => 'phpunit-sv-ada', 'ip' => '10.99.0.2', 'domain' => $domain,
                'hour_start' => substr($t, 0, 13) . ':00:00', 'first_seen' => $t, 'last_seen' => $t, 'hits' => 1]);
        }
        static::getContainer()->get(SiteVisits::class)->purge();
        self::assertSame(['recent.example.com'], $this->db->fetchFirstColumn("SELECT domain FROM site_visit WHERE username = 'phpunit-sv-ada'"));
    }

    public function testPageFiltersAndCsv(): void
    {
        $this->session('phpunit-sv-ada', '10.99.0.2', 'AA-BB-CC-00-00-01', $this->at('-1 hour'));
        $this->session('phpunit-sv-ben', '10.99.0.4', 'AA-BB-CC-00-00-02', $this->at('-1 hour'));
        $this->import([
            $this->line('-30 minutes', 'www.facebook.com', '10.99.0.2'),
            $this->line('-20 minutes', 'static.xx.facebook.com', '10.99.0.4'),
            $this->line('-10 minutes', 'www.jumia.com.ng', '10.99.0.4'),
        ]);
        $today = $this->now->format('Y-m-d');

        $this->login(self::ADMIN);
        $crawler = $this->client->request('GET', '/site-visits', ['user' => 'phpunit-sv-ben', 'from' => $today, 'to' => $today]);
        self::assertResponseIsSuccessful();
        $table = $crawler->filter('#site-visits-table')->text();
        self::assertStringContainsString('www.jumia.com.ng', $table);
        self::assertStringNotContainsString('www.facebook.com', $table);
        self::assertStringContainsString('AA-BB-CC-00-00-02', $table);
        self::assertSelectorNotExists('#site-visits-settings', 'only superadmins change recording');

        $crawler = $this->client->request('GET', '/site-visits', ['q' => 'facebook', 'from' => $today, 'to' => $today]);
        self::assertStringContainsString('facebook.com', $crawler->filter('#top-sites')->text());
        self::assertStringContainsString('2 users', $crawler->filter('#top-sites')->text());

        $this->client->request('GET', '/site-visits.csv', ['user' => 'phpunit-sv-ben', 'from' => $today, 'to' => $today]);
        self::assertResponseIsSuccessful();
        $csv = $this->client->getInternalResponse()->getContent();
        self::assertStringStartsWith('first_seen,last_seen,voucher,device_mac,ip,site,lookups', $csv);
        self::assertSame(3, substr_count(trim($csv), "\n") + 1);
    }

    public function testCashiersCannotSeeVisits(): void
    {
        $this->login(self::CASHIER);
        $this->client->request('GET', '/site-visits');
        self::assertResponseStatusCodeSame(403);
    }

    public function testSuperadminChangesRecordingAndPortalSaysSo(): void
    {
        $this->client->request('GET', self::PORTAL_URL);
        self::assertSelectorTextContains('#site-visits-notice', 'for 90 days');

        $this->login(self::SUPER);
        $crawler = $this->client->request('GET', '/site-visits');
        $form = $crawler->filter('#site-visits-settings')->form();
        $form['days'] = '30';
        $this->client->submit($form);
        self::assertResponseRedirects('/site-visits');
        self::assertSame(json_encode(30), $this->db->fetchOne('SELECT value FROM settings WHERE setting = ?', [Setting::SITE_VISITS_DAYS]));

        $this->client->request('GET', self::PORTAL_URL);
        self::assertSelectorTextContains('#site-visits-notice', 'for 30 days');

        $crawler = $this->client->request('GET', '/site-visits');
        $form = $crawler->filter('#site-visits-settings')->form();
        $form['enabled']->untick();
        $this->client->submit($form);
        self::assertSame(json_encode(false), $this->db->fetchOne('SELECT value FROM settings WHERE setting = ?', [Setting::SITE_VISITS_ENABLED]));

        $this->login(self::ADMIN);
        $this->client->request('POST', '/site-visits/settings', ['_token' => 'x', 'days' => 5]);
        self::assertResponseStatusCodeSame(403);
    }
}
