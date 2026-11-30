<?php

namespace App\Tests\Functional;

use App\Entity\Radmin\User as AdminUser;
use App\Entity\Setting;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Customer feedback: the portal's "How is the Wi-Fi?" and Reports > Feedback
 */
class FeedbackTest extends WebTestCase
{
    private const SUPER = 'phpunit-fb-super';
    private const ADMIN = 'phpunit-fb-admin';
    private const VOUCHER = 'phpunitfb1';
    private const IP = '10.1.0.77';
    private const PORTAL_URL = '/uam?res=success&uamip=10.1.0.1&uamport=3990';

    private KernelBrowser $client;
    private Connection $db;
    private mixed $saved = false;

    protected function setUp(): void
    {
        $this->client = static::createClient([], ['REMOTE_ADDR' => self::IP]);
        $this->db = static::getContainer()->get('doctrine.dbal.default_connection');
        try {
            $this->db->executeQuery('SELECT 1 FROM feedback LIMIT 1');
        } catch (\Throwable $e) {
            self::markTestSkipped('Test database not available: ' . $e->getMessage());
        }
        $this->saved = $this->db->fetchOne('SELECT value FROM settings WHERE setting = ?', [Setting::FEEDBACK_ENABLED]);
        $this->cleanup();
        $this->db->insert('auth', ['username' => self::SUPER, 'password' => 'unused', 'role' => 'ROLE_SUPERADMIN']);
        $this->db->insert('auth', ['username' => self::ADMIN, 'password' => 'unused', 'role' => 'ROLE_ADMIN']);
    }

    protected function tearDown(): void
    {
        $this->cleanup();
        if (false !== $this->saved) {
            $this->db->insert('settings', ['setting' => Setting::FEEDBACK_ENABLED, 'value' => $this->saved]);
        }
        parent::tearDown();
    }

    private function cleanup(): void
    {
        $this->db->executeStatement('DELETE FROM auth WHERE username IN (?, ?)', [self::SUPER, self::ADMIN]);
        $this->db->executeStatement('DELETE FROM feedback WHERE username LIKE ?', ['phpunitfb%']);
        $this->db->executeStatement('DELETE FROM radacct WHERE UserName LIKE ?', ['phpunitfb%']);
        $this->db->delete('settings', ['setting' => Setting::FEEDBACK_ENABLED]);
    }

    private function online(string $user = self::VOUCHER, string $ip = self::IP): void
    {
        $this->db->insert('radacct', [
            'AcctSessionId' => 'fb-' . bin2hex(random_bytes(4)), 'AcctUniqueId' => bin2hex(random_bytes(16)), 'UserName' => $user,
            'NASIPAddress' => '127.0.0.1', 'AcctStartTime' => date('Y-m-d H:i:s', time() - 600), 'FramedIPAddress' => $ip,
            'CallingStationId' => 'AA-BB-CC-00-11-22', 'CalledStationId' => '',
        ]);
    }

    /** The token the portal page gives out, then a rating */
    private function send(int $rating, string $comment = ''): array
    {
        $crawler = $this->client->request('GET', self::PORTAL_URL);
        $i18n = json_decode($crawler->filter('#portal-i18n')->text(), true);
        self::assertNotEmpty($i18n['feedback_token'] ?? null);
        $this->client->request('POST', '/uam/feedback', ['rating' => $rating, 'comment' => $comment, '_token' => $i18n['feedback_token']]);

        return json_decode((string) $this->client->getResponse()->getContent(), true);
    }

    public function testOnlineCustomerRatesOncePerDay(): void
    {
        $this->online();
        self::assertSame(['ok' => true], $this->send(4, "Fast today\x07"));
        self::assertSame(
            ['username' => self::VOUCHER, 'mac' => 'AA-BB-CC-00-11-22', 'rating' => 4, 'comment' => 'Fast today'],
            $this->db->fetchAssociative('SELECT username, mac, rating, comment FROM feedback WHERE username = ?', [self::VOUCHER])
        );
        // Again the same day: replaces it
        self::assertSame(['ok' => true], $this->send(2, ''));
        self::assertSame([['rating' => 2, 'comment' => null]], $this->db->fetchAllAssociative('SELECT rating, comment FROM feedback WHERE username = ?', [self::VOUCHER]));
    }

    public function testNotOnlineOrBadInputIsRefused(): void
    {
        self::assertSame(['ok' => false, 'error' => 'feedback_failed'], $this->send(5));
        $this->online();
        self::assertSame(['ok' => false, 'error' => 'feedback_failed'], $this->send(6));
        self::assertSame(['ok' => false, 'error' => 'feedback_failed'], $this->send(0));
        $this->client->request('POST', '/uam/feedback', ['rating' => 5, '_token' => 'wrong']);
        self::assertResponseStatusCodeSame(400);
        self::assertSame(0, (int) $this->db->fetchOne('SELECT COUNT(*) FROM feedback WHERE username = ?', [self::VOUCHER]));
    }

    public function testAdminReportAndSwitchingOff(): void
    {
        foreach ([[5, 'Great', 0], [4, null, 1], [1, 'Too slow upstairs', 2], [2, null, 40]] as $i => [$rating, $comment, $daysAgo]) {
            $this->db->insert('feedback', [
                'username' => 'phpunitfb' . $i, 'day' => date('Y-m-d', strtotime("-$daysAgo days")), 'rating' => $rating,
                'comment' => $comment, 'created_at' => date('Y-m-d H:i:s', strtotime("-$daysAgo days")),
            ]);
        }
        $this->client->loginUser(static::getContainer()->get('doctrine')->getRepository(AdminUser::class)->find(self::ADMIN));
        $this->client->request('GET', '/feedback?show=low');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('#feedback-table', 'Too slow upstairs');
        self::assertSelectorTextNotContains('#feedback-table', 'Great');
        self::assertSelectorNotExists('#feedback-settings', 'only superadmins switch it off');

        $this->client->loginUser(static::getContainer()->get('doctrine')->getRepository(AdminUser::class)->find(self::SUPER));
        $crawler = $this->client->request('GET', '/feedback');
        $form = $crawler->filter('#feedback-settings')->form();
        $form['enabled']->untick();
        $this->client->submit($form);
        self::assertResponseRedirects('/feedback');

        $crawler = $this->client->request('GET', self::PORTAL_URL);
        self::assertSelectorNotExists('#feedback-form');
        $this->online();
        $this->client->request('POST', '/uam/feedback', ['rating' => 5, '_token' => 'x']);
        self::assertResponseStatusCodeSame(400);
    }

    public function testSummary(): void
    {
        foreach ([5, 4, 3] as $i => $rating) {
            $this->db->insert('feedback', ['username' => 'phpunitfbs' . $i, 'day' => date('Y-m-d'), 'rating' => $rating, 'created_at' => date('Y-m-d H:i:s')]);
        }
        $all = (int) $this->db->fetchOne('SELECT COUNT(*) FROM feedback WHERE created_at >= CURDATE() - INTERVAL 29 DAY');
        $s = static::getContainer()->get(\App\Feedback\Feedback::class)->summary();
        self::assertSame($all, $s['count']);
        self::assertGreaterThanOrEqual(1, $s['stars'][5]);
        $weekly = static::getContainer()->get(\App\Feedback\Feedback::class)->weekly(8);
        self::assertCount(8, $weekly);
        self::assertGreaterThanOrEqual(3, end($weekly)['count']);
    }
}
