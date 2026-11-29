<?php

namespace App\Tests\Functional;

use App\Entity\Radius\Group;
use App\Entity\Radmin\User as AdminUser;
use App\Util\VoucherService;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Voucher batches: creating, listing, printing and exporting
 */
class VoucherTest extends WebTestCase
{
    private const ADMIN = 'phpunit-vouchers';
    private const PREFIX = 'zzt';

    private KernelBrowser $client;
    private Connection $db;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->db = static::getContainer()->get('doctrine.dbal.default_connection');
        try {
            $this->db->executeQuery('SELECT 1 FROM voucher_batch LIMIT 1');
        } catch (\Throwable $e) {
            self::markTestSkipped('Test database not available: ' . $e->getMessage());
        }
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
        $users = $this->db->fetchFirstColumn('SELECT UserName FROM batch WHERE UserName LIKE ?', [self::PREFIX . '%']);
        foreach ($users as $u) {
            foreach (['radcheck', 'radreply', 'radusergroup', 'radacct'] as $table) {
                $this->db->delete($table, ['UserName' => $u]);
            }
            $this->db->delete('users', ['username' => $u]);
        }
        $ids = $this->db->fetchFirstColumn('SELECT DISTINCT batchID FROM batch WHERE UserName LIKE ?', [self::PREFIX . '%']);
        $this->db->executeStatement('DELETE FROM batch WHERE UserName LIKE ?', [self::PREFIX . '%']);
        foreach ($ids as $id) {
            $this->db->delete('voucher_batch', ['id' => $id]);
        }
        $this->db->delete('voucher_batch', ['created_by' => self::ADMIN]);
        $this->db->delete('auth', ['username' => self::ADMIN]);
    }

    private function login(): void
    {
        $admin = static::getContainer()->get('doctrine')->getRepository(AdminUser::class)->find(self::ADMIN);
        $this->client->loginUser($admin);
    }

    private function group(): Group
    {
        $group = static::getContainer()->get('doctrine')->getRepository(Group::class)->findOneBy([]);
        self::assertNotNull($group, 'the install has at least one group');

        return $group;
    }

    private function createBatch(int $quantity = 5): int
    {
        return static::getContainer()->get(VoucherService::class)
            ->createBatch('PHPUnit batch', $this->group(), $quantity, self::PREFIX, 6, 8, self::ADMIN);
    }

    public function testPagesNeedAdmin(): void
    {
        $this->client->request('GET', '/vouchers');
        self::assertResponseRedirects();
        $this->client->request('GET', '/vouchers/new');
        self::assertResponseRedirects();
    }

    public function testCreateBatchWithForm(): void
    {
        $this->login();
        $crawler = $this->client->request('GET', '/vouchers/new');
        self::assertResponseIsSuccessful();
        $form = $crawler->filter('form[name="voucher_batch"]')->form();
        $form['voucher_batch[name]'] = 'Form batch';
        $form['voucher_batch[quantity]'] = '3';
        $form['voucher_batch[prefix]'] = self::PREFIX;
        $form['voucher_batch[group]'] = (string) $this->group()->getId();
        $this->client->submit($form);
        self::assertResponseRedirects();
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.alert-success, .toast, .callout-success', '3 vouchers created');
        self::assertSelectorTextContains('.card-title', '3 vouchers, 0 used');
        self::assertCount(3, $this->client->getCrawler()->filter('tbody tr'));

        $count = $this->db->fetchOne('SELECT COUNT(*) FROM batch WHERE UserName LIKE ?', [self::PREFIX . '%']);
        self::assertSame(3, (int) $count);
    }

    public function testInvalidQuantityIsRejected(): void
    {
        $this->login();
        $crawler = $this->client->request('GET', '/vouchers/new');
        $form = $crawler->filter('form[name="voucher_batch"]')->form();
        $form['voucher_batch[quantity]'] = '5000';
        $form['voucher_batch[prefix]'] = 'bad prefix!';
        $form['voucher_batch[group]'] = (string) $this->group()->getId();
        $this->client->submit($form);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, (int) $this->db->fetchOne('SELECT COUNT(*) FROM voucher_batch WHERE name = ?', ['Form batch']));
    }

    public function testVouchersAreUniqueAndInGroup(): void
    {
        $id = $this->createBatch(20);
        $vouchers = static::getContainer()->get(VoucherService::class)->getVouchers($id);
        self::assertCount(20, $vouchers);
        $names = array_column($vouchers, 'username');
        self::assertCount(20, array_unique($names));
        foreach ($vouchers as $v) {
            self::assertMatchesRegularExpression('/^zzt[a-z2-9]{6}$/', $v['username']);
            self::assertMatchesRegularExpression('/^[a-z2-9]{8}$/', $v['password']);
            self::assertSame($this->group()->getName(), $v['group_name']);
            self::assertSame(0, (int) $v['used']);
        }
    }

    public function testUsedVoucherIsCountedAndLeftOffUnusedPrint(): void
    {
        $id = $this->createBatch(3);
        $first = static::getContainer()->get(VoucherService::class)->getVouchers($id)[0]['username'];
        $this->db->insert('radacct', [
            'AcctSessionId' => 'phpunit', 'AcctUniqueId' => md5('phpunit' . $first), 'UserName' => $first,
            'NASIPAddress' => '127.0.0.1', 'AcctStartTime' => date('Y-m-d H:i:s'),
            'CalledStationId' => '', 'CallingStationId' => '00-11-22-33-44-55', 'FramedIPAddress' => '10.1.0.9',
        ]);

        $this->login();
        $this->client->request('GET', '/vouchers');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('#batches-table', 'PHPUnit batch');

        $this->client->request('GET', "/vouchers/$id/print?unused=1");
        self::assertResponseIsSuccessful();
        self::assertCount(2, $this->client->getCrawler()->filter('.ticket'));
        self::assertStringNotContainsString($first, $this->client->getResponse()->getContent());
    }

    public function testPrintHasQrCodes(): void
    {
        $id = $this->createBatch(2);
        $this->login();
        $crawler = $this->client->request('GET', "/vouchers/$id/print");
        self::assertResponseIsSuccessful();
        self::assertCount(2, $crawler->filter('.ticket'));
        self::assertCount(2, $crawler->filter('.ticket .qr svg'));
        self::assertStringNotContainsString('<?xml', $this->client->getResponse()->getContent());
        // Standalone page: not the admin layout
        self::assertSelectorNotExists('.app-sidebar');
    }

    public function testCsvExport(): void
    {
        $id = $this->createBatch(4);
        $this->login();
        $this->client->request('GET', "/vouchers/$id.csv");
        self::assertResponseIsSuccessful();
        self::assertStringStartsWith('text/csv', $this->client->getResponse()->headers->get('Content-Type'));
        self::assertStringContainsString('PHPUnit-batch.csv', $this->client->getResponse()->headers->get('Content-Disposition'));
        $lines = array_filter(explode("\n", $this->client->getInternalResponse()->getContent()));
        self::assertCount(5, $lines);
        self::assertSame('username,password,group,data_limit_bytes,time_limit_seconds,used', $lines[0]);
    }

    public function testUnknownBatchIs404(): void
    {
        $this->login();
        $this->client->request('GET', '/vouchers/999999');
        self::assertResponseStatusCodeSame(404);
    }
}
