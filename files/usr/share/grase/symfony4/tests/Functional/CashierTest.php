<?php

namespace App\Tests\Functional;

use App\Entity\Radius\Group;
use App\Entity\Radmin\User as AdminUser;
use App\Util\VoucherService;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Cashier accounts: sell vouchers, see their own sales today, nothing else
 */
class CashierTest extends WebTestCase
{
    private const CASHIER = 'phpunit-cashier';
    private const OTHER = 'phpunit-cashier2';
    private const ADMIN = 'phpunit-cashadmin';
    private const PREFIX = 'zzc';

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

    public function testCashierHomeIsVouchersAndMenuIsLimited(): void
    {
        $this->login(self::CASHIER);
        $this->client->request('GET', '/');
        self::assertResponseRedirects('/vouchers');
        $crawler = $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        $menu = $crawler->filter('.app-sidebar')->text();
        self::assertStringContainsString('Vouchers', $menu);
        foreach (['Settings', 'Reports', 'Payments', 'Groups', 'Users', 'Audit', 'Staff'] as $hidden) {
            self::assertStringNotContainsString($hidden, $menu, "$hidden is not in a cashier's menu");
        }
        self::assertSelectorNotExists('form[role="search"]');
    }

    public function testCashierCannotOpenOtherPages(): void
    {
        $this->login(self::CASHIER);
        foreach (['/reports', '/payments', '/payments/plans', '/groups/', '/users', '/user/new', '/settings/network', '/settings/payments', '/staff', '/session', '/audit'] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseStatusCodeSame(403, "$url is closed to cashiers");
        }
    }

    public function testCashierSellsAndSeesOnlyOwnVouchers(): void
    {
        $mine = $this->batch(self::CASHIER, 3, 20000);
        $theirs = $this->batch(self::OTHER, 2, 50000);

        $this->login(self::CASHIER);
        $crawler = $this->client->request('GET', '/vouchers');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('#batches-table', 'PHPUnit ' . self::CASHIER);
        self::assertSelectorTextNotContains('#batches-table', 'PHPUnit ' . self::OTHER);
        self::assertStringContainsString('₦600', $crawler->filter('.info-box')->eq(1)->text(), '3 vouchers at ₦200');
        self::assertSelectorNotExists('th:contains("Staff")');

        $this->client->request('GET', "/vouchers/$mine/print");
        self::assertResponseIsSuccessful();
        foreach (["/vouchers/$theirs", "/vouchers/$theirs/print", "/vouchers/$theirs.csv"] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseStatusCodeSame(404, "$url is another cashier's batch");
        }
    }

    public function testCashierCreatesBatchWithPrice(): void
    {
        $this->login(self::CASHIER);
        $crawler = $this->client->request('GET', '/vouchers/new');
        $form = $crawler->filter('form[name="voucher_batch"]')->form();
        $form['voucher_batch[name]'] = 'PHPUnit counter';
        $form['voucher_batch[quantity]'] = '2';
        $form['voucher_batch[prefix]'] = self::PREFIX;
        $form['voucher_batch[price]'] = '150';
        $form['voucher_batch[group]'] = (string) static::getContainer()->get('doctrine')->getRepository(Group::class)->findOneBy([])->getId();
        $this->client->submit($form);
        self::assertResponseRedirects();
        $row = $this->db->fetchAssociative('SELECT created_by, price_kobo FROM voucher_batch WHERE name = ?', ['PHPUnit counter']);
        self::assertSame(self::CASHIER, $row['created_by']);
        self::assertSame(15000, (int) $row['price_kobo']);
    }

    public function testAdminSeesEveryonesSales(): void
    {
        $this->batch(self::CASHIER, 3, 20000);
        $this->batch(self::OTHER, 2, 50000);
        $this->login(self::ADMIN);
        $crawler = $this->client->request('GET', '/vouchers');
        self::assertSelectorTextContains('#batches-table', 'PHPUnit ' . self::OTHER);
        $byStaff = $crawler->filter('.card')->reduce(static fn ($c) => str_contains($c->text(), 'Today by staff member'));
        self::assertCount(1, $byStaff);
        self::assertStringContainsString(self::CASHIER, $byStaff->text());
        self::assertStringContainsString('₦1,000', $byStaff->text());
    }
}
