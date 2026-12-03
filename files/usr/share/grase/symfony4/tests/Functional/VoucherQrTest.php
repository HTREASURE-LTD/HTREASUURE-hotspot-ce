<?php

namespace App\Tests\Functional;

use App\Entity\Radius\Group;
use App\Entity\Radmin\User as AdminUser;
use App\Entity\Setting;
use App\Util\VoucherQr;
use App\Util\VoucherService;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * QR codes for the cashier: receipt-printer tickets, the QR code on screen,
 * and the ticket on a user's page
 */
class VoucherQrTest extends WebTestCase
{
    private const CASHIER = 'phpunit-qrcashier';
    private const OTHER = 'phpunit-qrcashier2';
    private const ADMIN = 'phpunit-qradmin';
    private const PREFIX = 'zzq';

    private KernelBrowser $client;
    private Connection $db;
    private mixed $savedLanIp;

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
        foreach ([self::CASHIER => 'ROLE_CASHIER', self::OTHER => 'ROLE_CASHIER', self::ADMIN => 'ROLE_SUPERADMIN'] as $user => $role) {
            $this->db->insert('auth', ['username' => $user, 'password' => 'unused', 'role' => $role]);
        }
        $this->savedLanIp = $this->db->fetchOne('SELECT value FROM settings WHERE setting = ?', [Setting::NETWORK_LAN_IP]);
        $this->db->delete('settings', ['setting' => Setting::NETWORK_LAN_IP]);
        $this->db->insert('settings', ['setting' => Setting::NETWORK_LAN_IP, 'value' => json_encode('10.9.0.1')]);
    }

    protected function tearDown(): void
    {
        $this->cleanup();
        $this->db->delete('settings', ['setting' => Setting::NETWORK_LAN_IP]);
        if (false !== $this->savedLanIp) {
            $this->db->insert('settings', ['setting' => Setting::NETWORK_LAN_IP, 'value' => $this->savedLanIp]);
        }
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

    private function batch(string $by, int $count, ?int $priceKobo = null): int
    {
        $group = static::getContainer()->get('doctrine')->getRepository(Group::class)->findOneBy([]);

        return static::getContainer()->get(VoucherService::class)
            ->createBatch('PHPUnit QR', $group, $count, self::PREFIX, 6, 6, $by, $priceKobo);
    }

    private function vouchers(int $batch): array
    {
        return static::getContainer()->get(VoucherService::class)->getVouchers($batch);
    }

    private function qr(): VoucherQr
    {
        return static::getContainer()->get(VoucherQr::class);
    }

    public function testQrLinkUsesTheLanAddressAndTheFragment(): void
    {
        self::assertSame('http://10.9.0.1/grase/uam#u=ab%20c&p=x%26y', $this->qr()->loginUrl('ab c', 'x&y'));

        $this->db->update('settings', ['value' => json_encode('not an ip')], ['setting' => Setting::NETWORK_LAN_IP]);
        static::getContainer()->get('doctrine')->getManager()->clear(); // settings are entities: read again
        self::assertSame('http://10.1.0.1/grase/uam#u=a&p=b', $this->qr()->loginUrl('a', 'b'));
    }

    public function testReceiptTicketsOnePerVoucherWithPrice(): void
    {
        $id = $this->batch(self::CASHIER, 3, 50000);
        $this->login(self::CASHIER);
        $crawler = $this->client->request('GET', "/vouchers/$id/print?size=receipt");
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('no-store', $this->client->getResponse()->headers->get('Cache-Control'));
        self::assertCount(3, $crawler->filter('.roll .ticket'));
        self::assertCount(3, $crawler->filter('.ticket .qr svg'));
        self::assertStringContainsString('58mm', $this->client->getResponse()->getContent());
        self::assertSelectorTextContains('.ticket .plan', '₦500');
        $first = $this->vouchers($id)[0];
        self::assertSelectorTextContains('.ticket[data-username="' . $first['username'] . '"] .creds', $first['password']);
        self::assertSelectorNotExists('.app-sidebar');

        // One voucher of the batch
        $crawler = $this->client->request('GET', "/vouchers/$id/print?size=receipt&only=" . $first['username']);
        self::assertCount(1, $crawler->filter('.ticket'));
        self::assertSame($first['username'], $crawler->filter('.ticket')->attr('data-username'));

        // Not in this batch
        $this->client->request('GET', "/vouchers/$id/print?size=receipt&only=nobody");
        self::assertResponseStatusCodeSame(404);

        // The A4 sheet still works, with ?only too
        $crawler = $this->client->request('GET', "/vouchers/$id/print?only=" . $first['username']);
        self::assertCount(1, $crawler->filter('.sheet .ticket'));
    }

    public function testQrOnScreenForOwnVouchersOnly(): void
    {
        $id = $this->batch(self::CASHIER, 2);
        $voucher = $this->vouchers($id)[0];

        $this->login(self::CASHIER);
        $crawler = $this->client->request('GET', "/vouchers/$id");
        self::assertResponseIsSuccessful();
        $button = $crawler->filter('button[data-username="' . $voucher['username'] . '"]');
        self::assertCount(1, $button);
        self::assertSame("/vouchers/$id/qr/{$voucher['username']}.svg", $button->attr('data-qr'));
        self::assertSame("/vouchers/$id/print?size=receipt&only={$voucher['username']}", $button->attr('data-print'));
        self::assertSelectorExists('#qr-modal');
        self::assertSelectorExists('#print-receipts');

        $this->client->request('GET', "/vouchers/$id/qr/{$voucher['username']}.svg");
        self::assertResponseIsSuccessful();
        $response = $this->client->getResponse();
        self::assertSame('image/svg+xml', $response->headers->get('Content-Type'));
        self::assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        self::assertSame($this->qr()->svg($voucher['username'], $voucher['password']), $response->getContent());
        self::assertStringStartsWith('<svg', $response->getContent());

        // A voucher of another batch, through this batch: not found
        $other = $this->batch(self::OTHER, 1);
        $otherVoucher = $this->vouchers($other)[0];
        $this->client->request('GET', "/vouchers/$id/qr/{$otherVoucher['username']}.svg");
        self::assertResponseStatusCodeSame(404);
        // Another cashier's batch: not found
        $this->client->request('GET', "/vouchers/$other/qr/{$otherVoucher['username']}.svg");
        self::assertResponseStatusCodeSame(404);
        $this->client->request('GET', "/vouchers/$other/print?size=receipt");
        self::assertResponseStatusCodeSame(404);
    }

    /** The user page is for superadmins; the ticket itself for any admin */
    public function testTicketFromTheUserPage(): void
    {
        $id = $this->batch(self::ADMIN, 1);
        $voucher = $this->vouchers($id)[0];

        $this->login(self::ADMIN);
        // createBatch() used this kernel's entity manager: load the account afresh, as a real request does
        static::getContainer()->get('doctrine')->getManager()->clear();
        $crawler = $this->client->request('GET', "/user/{$voucher['username']}/edit");
        self::assertResponseIsSuccessful();
        self::assertSame("/vouchers/ticket/{$voucher['username']}/qr.svg", $crawler->filter('#user-ticket img')->attr('src'));

        $crawler = $this->client->request('GET', "/vouchers/ticket/{$voucher['username']}");
        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('.roll .ticket'));
        self::assertSelectorTextContains('.ticket .creds', $voucher['password']);
        $crawler = $this->client->request('GET', "/vouchers/ticket/{$voucher['username']}?size=a4");
        self::assertCount(1, $crawler->filter('.sheet .ticket'));

        $this->client->request('GET', "/vouchers/ticket/{$voucher['username']}/qr.svg");
        self::assertSame($this->qr()->svg($voucher['username'], $voucher['password']), $this->client->getResponse()->getContent());

        // An account without a password (e.g. a MAC login) has no ticket
        $this->db->delete('radcheck', ['UserName' => $voucher['username'], 'Attribute' => 'Cleartext-Password']);
        $this->client->request('GET', "/vouchers/ticket/{$voucher['username']}");
        self::assertResponseStatusCodeSame(404);
        $this->client->request('GET', "/user/{$voucher['username']}/edit");
        self::assertSelectorNotExists('#user-ticket');
    }

    public function testCashiersCannotPrintAnyAccount(): void
    {
        $id = $this->batch(self::CASHIER, 1);
        $voucher = $this->vouchers($id)[0];
        $this->login(self::CASHIER);
        $this->client->request('GET', "/vouchers/ticket/{$voucher['username']}");
        self::assertResponseStatusCodeSame(403);
        $this->client->request('GET', "/vouchers/ticket/{$voucher['username']}/qr.svg");
        self::assertResponseStatusCodeSame(403);
    }
}
