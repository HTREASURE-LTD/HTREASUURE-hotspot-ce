<?php

namespace App\Tests\Functional;

use App\Entity\Radius\Group;
use App\Entity\Radmin\User as AdminUser;
use App\Entity\Setting;
use App\Payment\PaymentService;
use App\Tests\Payment\MockPaymentApi;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Paid access: plans on the portal, Paystack and Flutterwave (mocked APIs),
 * verification, vouchers, webhooks and the admin pages
 */
class PaymentTest extends WebTestCase
{
    private const ADMIN = 'phpunit-payments';
    private const EMAIL = 'buyer@phpunit.test';
    private const PAYSTACK_KEY = 'sk_test_0123456789abcdef0123456789abcdef';
    private const FLW_KEY = 'FLWSECK_TEST-0123456789abcdef0123456789abcdef-X';
    private const FLW_HASH = 'phpunit-webhook-hash';
    private const PORTAL_URL = '/uam?res=notyet&challenge=00112233445566778899aabbccddeeff&uamip=10.1.0.1&uamport=3990&mac=AA-BB-CC-DD-EE-01&ip=10.1.0.9';

    private const SETTINGS = [Setting::PAYMENTS_ENABLED, Setting::PAYMENTS_PAYSTACK_SECRET, Setting::PAYMENTS_FLUTTERWAVE_SECRET,
        Setting::PAYMENTS_FLUTTERWAVE_HASH, Setting::NETWORK_LAN_IP];

    private KernelBrowser $client;
    private Connection $db;
    private array $savedSettings = [];
    private int $planId;
    private Group $group;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->db = static::getContainer()->get('doctrine.dbal.default_connection');
        try {
            $this->db->executeQuery('SELECT 1 FROM payment LIMIT 1');
        } catch (\Throwable $e) {
            self::markTestSkipped('Test database not available: ' . $e->getMessage());
        }
        MockPaymentApi::reset();
        foreach (self::SETTINGS as $name) {
            $this->savedSettings[$name] = $this->db->fetchOne('SELECT value FROM settings WHERE setting = ?', [$name]);
        }
        $this->cleanup();
        $this->db->insert('auth', ['username' => self::ADMIN, 'password' => 'unused', 'role' => 'ROLE_SUPERADMIN']);
        $this->setSetting(Setting::NETWORK_LAN_IP, '10.1.0.1');

        $this->group = static::getContainer()->get('doctrine')->getRepository(Group::class)->findOneBy([], ['id' => 'ASC']);
        $this->planId = $this->payments()->savePlan(null, 'PHPUnit 1 hour', 'Valid today', 50000, $this->group, true, 0);
    }

    protected function tearDown(): void
    {
        $this->cleanup();
        foreach ($this->savedSettings as $name => $value) {
            $this->db->delete('settings', ['setting' => $name]);
            if (false !== $value) {
                $this->db->insert('settings', ['setting' => $name, 'value' => $value]);
            }
        }
        MockPaymentApi::reset();
        parent::tearDown();
    }

    private function cleanup(): void
    {
        $users = $this->db->fetchFirstColumn('SELECT username FROM payment WHERE email LIKE ? AND username IS NOT NULL', ['%@phpunit.test']);
        foreach ($users as $u) {
            foreach (['radcheck', 'radreply', 'radusergroup'] as $table) {
                $this->db->delete($table, ['UserName' => $u]);
            }
            $this->db->delete('users', ['username' => $u]);
        }
        $this->db->executeStatement('DELETE FROM payment WHERE email LIKE ?', ['%@phpunit.test']);
        $this->db->executeStatement('DELETE FROM payment_plan WHERE name LIKE ?', ['PHPUnit%']);
        $this->db->delete('auth', ['username' => self::ADMIN]);
    }

    private function payments(): PaymentService
    {
        return static::getContainer()->get(PaymentService::class);
    }

    private function setSetting(string $name, mixed $value): void
    {
        $this->db->delete('settings', ['setting' => $name]);
        $this->db->insert('settings', ['setting' => $name, 'value' => json_encode($value)]);
    }

    private function enable(bool $paystack = true, bool $flutterwave = true): void
    {
        $this->setSetting(Setting::PAYMENTS_ENABLED, true);
        $this->setSetting(Setting::PAYMENTS_PAYSTACK_SECRET, $paystack ? self::PAYSTACK_KEY : '');
        $this->setSetting(Setting::PAYMENTS_FLUTTERWAVE_SECRET, $flutterwave ? self::FLW_KEY : '');
        $this->setSetting(Setting::PAYMENTS_FLUTTERWAVE_HASH, $flutterwave ? self::FLW_HASH : '');
    }

    private function login(): void
    {
        $this->client->loginUser(static::getContainer()->get('doctrine')->getRepository(AdminUser::class)->find(self::ADMIN));
    }

    private function mockPaystack(string $status = 'success', int $amount = 50000, string $currency = 'NGN'): void
    {
        MockPaymentApi::$routes['POST https://api.paystack.co/transaction/initialize'] = static fn () => [200, [
            'status' => true, 'message' => 'Authorization URL created',
            'data'   => ['authorization_url' => 'https://checkout.paystack.com/phpunit', 'access_code' => 'x', 'reference' => 'ignored'],
        ]];
        MockPaymentApi::$routes['GET https://api.paystack.co/transaction/verify/'] = static function (string $method, string $url) use ($status, $amount, $currency) {
            $reference = rawurldecode(substr($url, strrpos($url, '/') + 1));

            return [200, ['status' => true, 'message' => 'Verification successful', 'data' => [
                'id' => 4099, 'status' => $status, 'reference' => $reference, 'amount' => $amount, 'currency' => $currency, 'gateway_response' => 'Approved',
            ]]];
        };
    }

    private function mockFlutterwave(string $status = 'successful', float $amount = 500.00): void
    {
        MockPaymentApi::$routes['POST https://api.flutterwave.com/v3/payments'] = static fn () => [200, [
            'status' => 'success', 'message' => 'Hosted Link', 'data' => ['link' => 'https://checkout.flutterwave.com/v3/hosted/pay/phpunit'],
        ]];
        MockPaymentApi::$routes['GET https://api.flutterwave.com/v3/transactions/verify_by_reference'] = static function (string $m, string $url) use ($status, $amount) {
            parse_str((string) parse_url($url, PHP_URL_QUERY), $q);

            return [200, ['status' => 'success', 'message' => 'Transaction fetched', 'data' => [
                'id' => 7788, 'tx_ref' => $q['tx_ref'] ?? '', 'status' => $status, 'amount' => $amount, 'currency' => 'NGN', 'processor_response' => 'Approved',
            ]]];
        };
    }

    /** Submit the portal's Buy access form and return the payment it created */
    private function buy(string $provider): array
    {
        $crawler = $this->client->request('GET', self::PORTAL_URL);
        self::assertResponseIsSuccessful();
        $form = $crawler->filter('form#pay-form')->form();
        $form['email'] = self::EMAIL;
        $form['plan']->select((string) $this->planId);
        $form['provider']->select($provider);
        $this->client->submit($form);

        $reference = $this->db->fetchOne('SELECT reference FROM payment WHERE email = ? ORDER BY id DESC LIMIT 1', [self::EMAIL]);
        self::assertNotFalse($reference, 'a payment was recorded');

        return $this->payments()->payment($reference);
    }

    public function testPortalShowsPlansOnlyWhenEnabled(): void
    {
        $this->setSetting(Setting::PAYMENTS_ENABLED, false);
        $this->setSetting(Setting::PAYMENTS_PAYSTACK_SECRET, self::PAYSTACK_KEY);
        $this->client->request('GET', self::PORTAL_URL);
        self::assertSelectorNotExists('#pay-form');

        $this->enable();
        $this->client->request('GET', self::PORTAL_URL);
        self::assertSelectorExists('#pay-form');
        self::assertSelectorTextContains('#pay-form', 'PHPUnit 1 hour');
        self::assertSelectorTextContains('#pay-form', '₦500');
        self::assertCount(2, $this->client->getCrawler()->filter('#pay-form input[name="provider"]'));
        self::assertSelectorExists('#pay-form input[name="mac"][value="AA-BB-CC-DD-EE-01"]');

        // Hidden plans are not offered
        $this->db->update('payment_plan', ['active' => 0], ['id' => $this->planId]);
        $this->client->request('GET', self::PORTAL_URL);
        self::assertSelectorNotExists('#pay-form');
    }

    public function testPaystackPaymentGivesAVoucherOnce(): void
    {
        $this->enable();
        $this->mockPaystack();
        $payment = $this->buy('paystack');

        self::assertResponseRedirects('https://checkout.paystack.com/phpunit');
        self::assertSame('pending', $payment['status']);
        self::assertSame('AA-BB-CC-DD-EE-01', $payment['mac']);
        $init = MockPaymentApi::$requests[0];
        self::assertSame(50000, $init['body']['amount'], 'Paystack amounts are in kobo');
        self::assertSame('NGN', $init['body']['currency']);
        self::assertSame($payment['reference'], $init['body']['reference']);
        self::assertSame('http://10.1.0.1/uam/pay/' . $payment['reference'], $init['body']['callback_url']);
        self::assertSame(['Authorization: Bearer ' . self::PAYSTACK_KEY], $init['headers']['authorization']);

        // The customer comes back; the payment is verified with Paystack
        $this->client->request('GET', '/uam/pay/' . $payment['reference'] . '?trxref=x&reference=' . $payment['reference']);
        self::assertResponseIsSuccessful();
        self::assertSame('no-store, private', $this->client->getResponse()->headers->get('Cache-Control'));
        $paid = $this->payments()->payment($payment['reference']);
        self::assertSame('paid', $paid['status']);
        self::assertSame('4099', $paid['provider_ref']);
        self::assertSelectorTextContains('#paid-username', $paid['username']);
        $password = $this->db->fetchOne("SELECT Value FROM radcheck WHERE UserName = ? AND Attribute = 'Cleartext-Password'", [$paid['username']]);
        self::assertSelectorTextContains('#paid-password', $password);
        self::assertSame((string) $this->group->getId(), (string) $this->db->fetchOne('SELECT GroupName FROM radusergroup WHERE UserName = ?', [$paid['username']]));
        self::assertStringEndsWith('#u=' . $paid['username'] . '&p=' . $password . '&go=1', $this->client->getCrawler()->filter('#connect-now')->attr('href'));

        // Coming back again (or a webhook) does not create a second voucher
        $this->client->request('GET', '/uam/pay/' . $payment['reference']);
        self::assertSame($paid['username'], $this->payments()->payment($payment['reference'])['username']);
        self::assertSame(1, (int) $this->db->fetchOne('SELECT COUNT(*) FROM users WHERE comment LIKE ?', ['%' . $payment['reference'] . '%']));
    }

    public function testFlutterwavePayment(): void
    {
        $this->enable();
        $this->mockFlutterwave();
        $payment = $this->buy('flutterwave');

        self::assertResponseRedirects('https://checkout.flutterwave.com/v3/hosted/pay/phpunit');
        $init = MockPaymentApi::$requests[0];
        self::assertSame('500.00', $init['body']['amount'], 'Flutterwave amounts are in naira');
        self::assertSame($payment['reference'], $init['body']['tx_ref']);
        self::assertSame(self::EMAIL, $init['body']['customer']['email']);

        $this->client->request('GET', '/uam/pay/' . $payment['reference'] . '?status=successful&tx_ref=' . $payment['reference'] . '&transaction_id=7788');
        self::assertResponseIsSuccessful();
        self::assertSame('paid', $this->payments()->payment($payment['reference'])['status']);
        self::assertSelectorExists('#connect-now');
    }

    public function testUnderpaymentGetsNoVoucher(): void
    {
        $this->enable();
        $this->mockPaystack('success', 100);
        $payment = $this->buy('paystack');
        $this->client->request('GET', '/uam/pay/' . $payment['reference']);
        $after = $this->payments()->payment($payment['reference']);
        self::assertSame('failed', $after['status']);
        self::assertNull($after['username']);
        self::assertStringContainsString('expected NGN 50000', $after['message']);
        self::assertSelectorNotExists('#connect-now');
    }

    public function testWrongCurrencyGetsNoVoucher(): void
    {
        $this->enable();
        $this->mockPaystack('success', 50000, 'USD');
        $payment = $this->buy('paystack');
        $this->client->request('GET', '/uam/pay/' . $payment['reference']);
        self::assertSame('failed', $this->payments()->payment($payment['reference'])['status']);
    }

    public function testPendingUntilTheProviderConfirms(): void
    {
        $this->enable();
        $this->mockPaystack('ongoing');
        $payment = $this->buy('paystack');
        $this->client->request('GET', '/uam/pay/' . $payment['reference']);
        self::assertResponseIsSuccessful();
        self::assertSame('pending', $this->payments()->payment($payment['reference'])['status']);
        self::assertSelectorExists('a[href$="/uam/pay/' . $payment['reference'] . '"]');

        $this->mockPaystack('success');
        $this->client->request('GET', '/uam/pay/' . $payment['reference']);
        self::assertSame('paid', $this->payments()->payment($payment['reference'])['status']);
    }

    public function testProviderErrorMarksPaymentFailed(): void
    {
        $this->enable();
        MockPaymentApi::$routes['POST https://api.paystack.co/transaction/initialize'] = static fn () => [401, ['status' => false, 'message' => 'Invalid key']];
        $payment = $this->buy('paystack');
        self::assertResponseStatusCodeSame(502);
        self::assertSame('failed', $payment['status']);
        self::assertStringContainsString('Invalid key', $payment['message']);
    }

    public function testBadInputIsRejected(): void
    {
        $this->enable();
        $this->mockPaystack();
        $this->client->request('POST', '/uam/pay', ['plan' => $this->planId, 'provider' => 'paystack', 'email' => self::EMAIL]);
        self::assertResponseStatusCodeSame(400, 'no CSRF token');

        $crawler = $this->client->request('GET', self::PORTAL_URL);
        $form = $crawler->filter('form#pay-form')->form();
        $form['email'] = 'not-an-email';
        $this->client->submit($form);
        self::assertResponseStatusCodeSame(400);
        self::assertSame(0, (int) $this->db->fetchOne('SELECT COUNT(*) FROM payment WHERE email = ?', ['not-an-email']));

        $this->client->request('GET', '/uam/pay/HT-00000000000000000000');
        self::assertResponseStatusCodeSame(404);
    }

    public function testTopUpAddsThePlanToAnExistingVoucher(): void
    {
        $this->enable();
        $this->mockPaystack();
        // A plan whose group gives 1 GiB and 30 minutes
        $this->db->insert('`groups`', ['name' => 'PHPUnit top-up', 'MaxOctets' => 1073741824, 'MaxSeconds' => 1800, 'lastUpdated' => date('Y-m-d H:i:s')]);
        $groupId = (int) $this->db->lastInsertId();
        $topupGroup = static::getContainer()->get('doctrine')->getRepository(Group::class)->find($groupId);
        $this->planId = $this->payments()->savePlan(null, 'PHPUnit top-up plan', null, 50000, $topupGroup, true, 0);
        // An existing voucher that has run out and expired
        $voucher = 'zztopup1';
        foreach (['radcheck'] as $t) {
            $this->db->delete($t, ['UserName' => $voucher]);
        }
        $this->db->delete('users', ['username' => $voucher]);
        $this->db->insert('users', ['username' => $voucher, 'comment' => 'top-up test']);
        foreach (['Cleartext-Password' => 'oldpass1', 'Max-Octets' => (string) (100 * 1048576), 'Max-All-Session' => '3600', 'Expiration' => 'January 01 2020 00:00:00'] as $attr => $value) {
            $this->db->insert('radcheck', ['UserName' => $voucher, 'Attribute' => $attr, 'op' => ':=', 'Value' => $value]);
        }

        try {
            $crawler = $this->client->request('GET', self::PORTAL_URL);
            $form = $crawler->filter('form#pay-form')->form();
            $form['email'] = self::EMAIL;
            $form['plan']->select((string) $this->planId);
            $form['provider']->select('paystack');
            $form['topup'] = $voucher;
            $this->client->submit($form);
            self::assertResponseRedirects('https://checkout.paystack.com/phpunit');
            $reference = $this->db->fetchOne('SELECT reference FROM payment WHERE email = ? ORDER BY id DESC LIMIT 1', [self::EMAIL]);

            $usersBefore = (int) $this->db->fetchOne('SELECT COUNT(*) FROM users');
            $this->client->request('GET', '/uam/pay/' . $reference);
            self::assertResponseIsSuccessful();
            self::assertSelectorTextContains('.payment', 'Voucher topped up');
            self::assertSelectorNotExists('#paid-password', 'a top-up never shows the voucher password');

            $check = fn (string $attr) => $this->db->fetchOne('SELECT Value FROM radcheck WHERE UserName = ? AND Attribute = ?', [$voucher, $attr]);
            self::assertSame((string) (100 * 1048576 + 1073741824), $check('Max-Octets'));
            self::assertSame('5400', $check('Max-All-Session'));
            self::assertFalse($check('Expiration'), 'an expiry in the past is removed');
            self::assertSame('oldpass1', $check('Cleartext-Password'));
            self::assertSame($usersBefore, (int) $this->db->fetchOne('SELECT COUNT(*) FROM users'), 'no new voucher');
            $paid = $this->payments()->payment($reference);
            self::assertSame('paid', $paid['status']);
            self::assertSame($voucher, $paid['username']);

            // Coming back again does not add it twice
            $this->client->request('GET', '/uam/pay/' . $reference);
            self::assertSame('5400', $check('Max-All-Session'));
        } finally {
            $this->db->delete('radcheck', ['UserName' => $voucher]);
            $this->db->delete('users', ['username' => $voucher]);
            $this->db->executeStatement('DELETE FROM payment WHERE email = ?', [self::EMAIL]);
            $this->db->delete('payment_plan', ['id' => $this->planId]);
            $this->db->delete('`groups`', ['id' => $groupId]);
        }
    }

    public function testTopUpOfUnknownVoucherIsRefused(): void
    {
        $this->enable();
        $this->mockPaystack();
        $crawler = $this->client->request('GET', self::PORTAL_URL);
        $form = $crawler->filter('form#pay-form')->form();
        $form['email'] = self::EMAIL;
        $form['topup'] = 'no-such-voucher';
        $this->client->submit($form);
        self::assertResponseStatusCodeSame(400);
        self::assertSelectorTextContains('.payment', 'could not find that voucher');
        self::assertSame(0, (int) $this->db->fetchOne('SELECT COUNT(*) FROM payment WHERE email = ?', [self::EMAIL]));
    }

    public function testPaystackWebhookIsSigned(): void
    {
        $this->enable();
        $this->mockPaystack();
        $payment = $this->payments()->createPayment($this->payments()->plan($this->planId), 'paystack', self::EMAIL, null, null);
        $body = json_encode(['event' => 'charge.success', 'data' => ['reference' => $payment['reference'], 'amount' => 50000]]);

        $this->client->request('POST', '/payment-webhook/paystack', [], [], ['HTTP_X_PAYSTACK_SIGNATURE' => hash_hmac('sha512', $body, 'wrong')], $body);
        self::assertResponseStatusCodeSame(400);
        self::assertSame('pending', $this->payments()->payment($payment['reference'])['status']);

        $this->client->request('POST', '/payment-webhook/paystack', [], [], ['HTTP_X_PAYSTACK_SIGNATURE' => hash_hmac('sha512', $body, self::PAYSTACK_KEY)], $body);
        self::assertResponseIsSuccessful();
        self::assertSame('paid', $this->payments()->payment($payment['reference'])['status']);
    }

    public function testFlutterwaveWebhookNeedsTheHash(): void
    {
        $this->enable();
        $this->mockFlutterwave();
        $payment = $this->payments()->createPayment($this->payments()->plan($this->planId), 'flutterwave', self::EMAIL, null, null);
        $body = json_encode(['event' => 'charge.completed', 'data' => ['tx_ref' => $payment['reference'], 'status' => 'successful']]);

        $this->client->request('POST', '/payment-webhook/flutterwave', [], [], ['HTTP_VERIF_HASH' => 'wrong'], $body);
        self::assertResponseStatusCodeSame(400);
        $this->client->request('POST', '/payment-webhook/flutterwave', [], [], ['HTTP_VERIF_HASH' => self::FLW_HASH], $body);
        self::assertResponseIsSuccessful();
        self::assertSame('paid', $this->payments()->payment($payment['reference'])['status']);
    }

    public function testAdminPagesNeedLogin(): void
    {
        foreach (['/payments', '/payments/plans', '/settings/payments'] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseRedirects(null, null, $url);
        }
    }

    public function testCreatePlanThroughForm(): void
    {
        $this->login();
        $crawler = $this->client->request('GET', '/payments/plans/new');
        self::assertResponseIsSuccessful();
        $form = $crawler->filter('form[name="payment_plan"]')->form();
        $form['payment_plan[name]'] = 'PHPUnit day pass';
        $form['payment_plan[price]'] = '1000.50';
        $form['payment_plan[group]'] = (string) $this->group->getId();
        $this->client->submit($form);
        self::assertResponseRedirects('/payments/plans');
        self::assertSame(100050, (int) $this->db->fetchOne('SELECT price_kobo FROM payment_plan WHERE name = ?', ['PHPUnit day pass']));

        $this->client->request('GET', '/payments/plans');
        self::assertSelectorTextContains('table', '₦1,000.50');
    }

    public function testKeysAreWriteOnly(): void
    {
        $this->login();
        $crawler = $this->client->request('GET', '/settings/payments');
        self::assertResponseIsSuccessful();
        $form = $crawler->filter('form[name="payment_settings"]')->form();
        $form['payment_settings[enabled]']->tick();
        $form['payment_settings[paystackSecret]'] = self::PAYSTACK_KEY;
        $this->client->submit($form);
        self::assertResponseRedirects('/settings/payments');
        self::assertSame(json_encode(self::PAYSTACK_KEY), $this->db->fetchOne('SELECT value FROM settings WHERE setting = ?', [Setting::PAYMENTS_PAYSTACK_SECRET]));

        // The key is never shown again, only its last 4 characters
        $crawler = $this->client->request('GET', '/settings/payments');
        $html = $this->client->getResponse()->getContent();
        self::assertStringNotContainsString(self::PAYSTACK_KEY, $html);
        self::assertStringContainsString('••••cdef', $html);
        self::assertStringContainsString('Test mode', $html);

        // Saving with the field empty keeps it
        $this->client->submit($crawler->filter('form[name="payment_settings"]')->form());
        self::assertSame(json_encode(self::PAYSTACK_KEY), $this->db->fetchOne('SELECT value FROM settings WHERE setting = ?', [Setting::PAYMENTS_PAYSTACK_SECRET]));

        // A wrong key is refused
        $form = $this->client->request('GET', '/settings/payments')->filter('form[name="payment_settings"]')->form();
        $form['payment_settings[paystackSecret]'] = 'pk_test_not_a_secret';
        $this->client->submit($form);
        self::assertResponseStatusCodeSame(422);

        // Not in the audit log, not on the Advanced settings page
        self::assertSame(0, (int) $this->db->fetchOne('SELECT COUNT(*) FROM audit_log WHERE context LIKE ?', ['%' . self::PAYSTACK_KEY . '%']));
        $this->client->request('GET', '/settings/advanced/data');
        self::assertStringNotContainsString(self::PAYSTACK_KEY, $this->client->getResponse()->getContent());
        $this->client->request('GET', '/settings/advanced/' . Setting::PAYMENTS_PAYSTACK_SECRET . '/edit');
        self::assertResponseStatusCodeSame(404);
    }

    public function testPaymentsListShowsPayments(): void
    {
        $this->enable();
        $this->mockPaystack();
        $payment = $this->buy('paystack');
        $this->client->request('GET', '/uam/pay/' . $payment['reference']);
        $this->login();
        $this->client->request('GET', '/payments');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('table', $payment['reference']);
        self::assertSelectorTextContains('table', 'Paid');
        self::assertSelectorTextContains('.info-box', '₦500');
    }
}
