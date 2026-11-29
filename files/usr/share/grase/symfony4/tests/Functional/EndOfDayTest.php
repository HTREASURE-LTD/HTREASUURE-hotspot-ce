<?php

namespace App\Tests\Functional;

use App\Entity\Radius\Group;
use App\Entity\Radmin\User as AdminUser;
use App\Util\VoucherService;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Vouchers > End of day: what each cashier sold on a day, and the printable sheet
 */
class EndOfDayTest extends WebTestCase
{
    private const CASHIER = 'phpunit-eod-cash';
    private const OTHER = 'phpunit-eod-cash2';
    private const ADMIN = 'phpunit-eod-admin';
    private const PREFIX = 'zze';

    private KernelBrowser $client;
    private Connection $db;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->db = static::getContainer()->get('doctrine.dbal.default_connection');
        try {
            $this->db->executeQuery('SELECT price_kobo FROM voucher_batch LIMIT 1');
        } catch (\Throwable $e) {
            self::markTestSkipped('Test database not available: ' . $e->getMessage());
        }
        $this->cleanup();
        foreach ([self::CASHIER => 'ROLE_CASHIER', self::OTHER => 'ROLE_CASHIER', self::ADMIN => 'ROLE_ADMIN'] as $user => $role) {
            $this->db->insert('auth', ['username' => $user, 'password' => 'unused', 'role' => $role]);
        }
    }

    protected function tearDown(): void
    {
        $this->cleanup();
        parent::tearDown();
    }

    private function cleanup(): void
    {
        $users = $this->db->fetchFirstColumn('SELECT UserName FROM batch WHERE UserName LIKE ?', [self::PREFIX . '%']);
        foreach ($users as $u) {
            foreach (['radcheck', 'radusergroup'] as $table) {
                $this->db->delete($table, ['UserName' => $u]);
            }
            $this->db->delete('users', ['username' => $u]);
        }
        $this->db->executeStatement('DELETE FROM batch WHERE UserName LIKE ?', [self::PREFIX . '%']);
        $this->db->executeStatement('DELETE FROM voucher_batch WHERE created_by IN (?, ?, ?)', [self::CASHIER, self::OTHER, self::ADMIN]);
        $this->db->executeStatement('DELETE FROM auth WHERE username IN (?, ?, ?)', [self::CASHIER, self::OTHER, self::ADMIN]);
    }

    private function login(string $user): void
    {
        $this->client->loginUser(static::getContainer()->get('doctrine')->getRepository(AdminUser::class)->find($user));
    }

    private function batch(string $by, int $count, ?int $priceKobo): int
    {
        $group = static::getContainer()->get('doctrine')->getRepository(Group::class)->findOneBy([]);

        return static::getContainer()->get(VoucherService::class)
            ->createBatch('PHPUnit ' . $by, $group, $count, self::PREFIX, 6, 6, $by, $priceKobo);
    }

    public function testCashierSeesOwnDayAndPrintsTheSheet(): void
    {
        $this->batch(self::CASHIER, 3, 20000);       // 3 x N200
        $this->batch(self::CASHIER, 2, null);        // no price
        $this->batch(self::OTHER, 4, 50000);         // someone else's
        $old = $this->batch(self::CASHIER, 5, 10000);
        $this->db->update('voucher_batch', ['created_at' => (new \DateTimeImmutable('yesterday 10:00'))->format('Y-m-d H:i:s')], ['id' => $old]);

        $this->login(self::CASHIER);
        $this->client->request('GET', '/vouchers');
        self::assertSelectorExists('#eod-link');
        $this->client->request('GET', '/vouchers/end-of-day?cashier=' . self::OTHER);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('#eod-total', '₦600');
        self::assertSelectorTextContains('#eod-vouchers', '5');
        self::assertSelectorNotExists('#eod-cashier', 'cashiers only see their own');
        self::assertStringNotContainsString(self::OTHER, (string) $this->client->getResponse()->getContent());
        self::assertSelectorTextContains('#eod-unpriced', '2 vouchers have no price');

        // Yesterday
        $this->client->request('GET', '/vouchers/end-of-day?date=' . (new \DateTimeImmutable('yesterday'))->format('Y-m-d'));
        self::assertSelectorTextContains('#eod-total', '₦500');

        // The printable sheet
        $this->client->request('GET', '/vouchers/end-of-day?print=1');
        self::assertResponseIsSuccessful();
        $html = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('Cash counted', $html);
        self::assertStringContainsString('Manager signature', $html);
        self::assertSame(1, $this->client->getCrawler()->filter('section.sheet')->count());
    }

    public function testAdminSeesEveryoneOrOneCashier(): void
    {
        $this->batch(self::CASHIER, 3, 20000);
        $this->batch(self::OTHER, 4, 50000);
        $this->login(self::ADMIN);
        $crawler = $this->client->request('GET', '/vouchers/end-of-day');
        self::assertResponseIsSuccessful();
        self::assertGreaterThanOrEqual(2, $crawler->filter('.eod-staff')->count());
        self::assertSelectorTextContains('body', self::CASHIER);
        self::assertSelectorTextContains('body', self::OTHER);

        $this->client->request('GET', '/vouchers/end-of-day?cashier=' . self::OTHER);
        self::assertSelectorTextContains('#eod-total', '₦2,000');
        self::assertSame(1, $this->client->getCrawler()->filter('.eod-staff')->count());

        $this->client->request('GET', '/vouchers/end-of-day?cashier=' . self::OTHER . '&print=1');
        self::assertSame(1, $this->client->getCrawler()->filter('section.sheet')->count());
    }

    public function testBadDateFallsBackToToday(): void
    {
        $this->login(self::CASHIER);
        foreach (['nonsense', '2999-01-01', '1990-01-01'] as $date) {
            $this->client->request('GET', '/vouchers/end-of-day?date=' . $date);
            self::assertResponseIsSuccessful();
            self::assertSame((new \DateTimeImmutable('today'))->format('Y-m-d'), $this->client->getCrawler()->filter('#eod-date')->attr('value'));
        }
        self::assertSelectorExists('#eod-empty');
    }

    public function testNeedsLogin(): void
    {
        $this->client->request('GET', '/vouchers/end-of-day');
        self::assertResponseRedirects();
    }
}
