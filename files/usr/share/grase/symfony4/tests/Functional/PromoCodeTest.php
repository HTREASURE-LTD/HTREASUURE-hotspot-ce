<?php

namespace App\Tests\Functional;

use App\Entity\Radius\Group;
use App\Entity\Radmin\User as AdminUser;
use App\Entity\Setting;
use App\Payment\PaymentService;
use App\Payment\PromoCodes;
use App\Tests\Payment\MockPaymentApi;
use App\Util\OpeningHours;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Promo codes: the admin page, the portal's pay form, the price charged,
 * dates, plan, use limits and the usage report
 */
class PromoCodeTest extends WebTestCase
{
    private const ADMIN = 'phpunit-promo';
    private const STAFF = 'phpunit-promo-staff';
    private const EMAIL = 'promo@phpunit.test';
    private const PAYSTACK_KEY = 'sk_test_0123456789abcdef0123456789abcdef';
    private const PORTAL_URL = '/uam?res=notyet&challenge=00112233445566778899aabbccddeeff&uamip=10.1.0.1&uamport=3990&mac=AA-BB-CC-DD-EE-01&ip=10.1.0.9';
    private const SETTINGS = [Setting::PAYMENTS_ENABLED, Setting::PAYMENTS_PAYSTACK_SECRET, Setting::PAYMENTS_FLUTTERWAVE_SECRET, Setting::NETWORK_LAN_IP];

    private KernelBrowser $client;
    private Connection $db;
    private array $savedSettings = [];
    private int $planId;
    private int $otherPlanId;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->db = static::getContainer()->get('doctrine.dbal.default_connection');
        try {
            $this->db->executeQuery('SELECT 1 FROM promo_code LIMIT 1');
        } catch (\Throwable $e) {
            self::markTestSkipped('Test database not available: ' . $e->getMessage());
        }
        MockPaymentApi::reset();
        foreach (self::SETTINGS as $name) {
            $this->savedSettings[$name] = $this->db->fetchOne('SELECT value FROM settings WHERE setting = ?', [$name]);
        }
        $this->cleanup();
        $this->db->insert('auth', ['username' => self::ADMIN, 'password' => 'unused', 'role' => 'ROLE_ADMIN']);
        $this->db->insert('auth', ['username' => self::STAFF, 'password' => 'unused', 'role' => 'ROLE_CASHIER']);
        $this->setSetting(Setting::NETWORK_LAN_IP, '10.1.0.1');
        $this->setSetting(Setting::PAYMENTS_ENABLED, true);
        $this->setSetting(Setting::PAYMENTS_PAYSTACK_SECRET, self::PAYSTACK_KEY);
        $this->setSetting(Setting::PAYMENTS_FLUTTERWAVE_SECRET, '');

        $group = static::getContainer()->get('doctrine')->getRepository(Group::class)->findOneBy([], ['id' => 'ASC']);
        $this->planId = $this->payments()->savePlan(null, 'PHPUnit promo day', null, 50000, $group, true, 0);
        $this->otherPlanId = $this->payments()->savePlan(null, 'PHPUnit promo week', null, 200000, $group, true, 1);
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
        $users = $this->db->fetchFirstColumn('SELECT username FROM payment WHERE email = ? AND username IS NOT NULL', [self::EMAIL]);
        foreach ($users as $u) {
            foreach (['radcheck', 'radreply', 'radusergroup'] as $table) {
                $this->db->delete($table, ['UserName' => $u]);
            }
            $this->db->delete('users', ['username' => $u]);
        }
        $this->db->delete('payment', ['email' => self::EMAIL]);
        $this->db->executeStatement("DELETE FROM promo_code WHERE code LIKE 'PHPU%'");
        $this->db->executeStatement('DELETE FROM payment_plan WHERE name LIKE ?', ['PHPUnit promo%']);
        $this->db->executeStatement('DELETE FROM auth WHERE username IN (?, ?)', [self::ADMIN, self::STAFF]);
    }

    private function payments(): PaymentService
    {
        return static::getContainer()->get(PaymentService::class);
    }

    private function promos(): PromoCodes
    {
        return static::getContainer()->get(PromoCodes::class);
    }

    private function setSetting(string $name, mixed $value): void
    {
        $this->db->delete('settings', ['setting' => $name]);
        $this->db->insert('settings', ['setting' => $name, 'value' => json_encode($value)]);
    }

    private function login(string $user = self::ADMIN): void
    {
        $this->client->loginUser(static::getContainer()->get('doctrine')->getRepository(AdminUser::class)->find($user));
    }

    private function addCode(string $code, string $kind, int $value, array $more = []): int
    {
        return $this->promos()->save(null, $more + [
            'code' => $code, 'kind' => $kind, 'value' => $value, 'plan_id' => null, 'starts_at' => null, 'ends_at' => null,
            'max_uses' => null, 'active' => true, 'note' => null,
        ]);
    }

    private function mockPaystack(): void
    {
        MockPaymentApi::$routes['POST https://api.paystack.co/transaction/initialize'] = static fn () => [200, [
            'status' => true, 'message' => 'Authorization URL created',
            'data'   => ['authorization_url' => 'https://checkout.paystack.com/phpunit', 'access_code' => 'x', 'reference' => 'ignored'],
        ]];
        MockPaymentApi::$routes['GET https://api.paystack.co/transaction/verify/'] = function (string $method, string $url) {
            $reference = rawurldecode(substr($url, strrpos($url, '/') + 1));
            // Paystack charges what it was asked for at initialize
            $amount = (int) $this->db->fetchOne('SELECT amount_kobo FROM payment WHERE reference = ?', [$reference]);

            return [200, ['status' => true, 'message' => 'Verification successful', 'data' => [
                'id' => 4099, 'status' => 'success', 'reference' => $reference, 'amount' => $amount, 'currency' => 'NGN', 'gateway_response' => 'Approved',
            ]]];
        };
    }

    /** Submit the portal's pay form with a code; returns the payment it created, or null */
    private function buy(string $code, ?int $planId = null): ?array
    {
        $crawler = $this->client->request('GET', self::PORTAL_URL);
        self::assertResponseIsSuccessful();
        $form = $crawler->filter('form#pay-form')->form();
        $form['email'] = self::EMAIL;
        $form['plan']->select((string) ($planId ?? $this->planId));
        $form['promo'] = $code;
        $this->client->submit($form);
        $reference = $this->db->fetchOne('SELECT reference FROM payment WHERE email = ? ORDER BY id DESC LIMIT 1', [self::EMAIL]);

        return false === $reference ? null : $this->payments()->payment($reference);
    }

    public function testPortalAsksForACodeOnlyWhileOneCanBeUsed(): void
    {
        $this->client->request('GET', self::PORTAL_URL);
        self::assertSelectorExists('#pay-form');
        self::assertSelectorNotExists('#promo-code');

        $id = $this->addCode('PHPU-ENDED', PromoCodes::PERCENT, 20, ['ends_at' => '2020-01-01 00:00:00']);
        $this->client->request('GET', self::PORTAL_URL);
        self::assertSelectorNotExists('#promo-code', 'an ended code does not count');

        $this->db->update('promo_code', ['ends_at' => null], ['id' => $id]);
        $this->client->request('GET', self::PORTAL_URL);
        self::assertSelectorExists('#promo-code');
        self::assertSelectorTextContains('#promo-details summary', 'Have a promo code?');
    }

    public function testPercentCodeLowersThePriceAndIsReported(): void
    {
        $this->addCode('PHPU20', PromoCodes::PERCENT, 20);
        $this->mockPaystack();
        $payment = $this->buy(' phpu 20 ');

        self::assertResponseRedirects('https://checkout.paystack.com/phpunit');
        self::assertSame(40000, (int) $payment['amount_kobo']);
        self::assertSame(10000, (int) $payment['discount_kobo']);
        self::assertSame('PHPU20', $payment['promo_code']);
        self::assertSame(40000, MockPaymentApi::$requests[0]['body']['amount'], 'Paystack is asked for the lower price');

        // Paid at the lower price: a voucher, and the page says what was saved
        $this->client->request('GET', '/uam/pay/' . $payment['reference']);
        $paid = $this->payments()->payment($payment['reference']);
        self::assertSame('paid', $paid['status']);
        self::assertSelectorTextContains('.payment', '₦400');
        self::assertSelectorTextContains('.payment', '₦100 off with PHPU20');

        // Report and payments list
        $this->login();
        $this->client->request('GET', '/payments/promo-codes');
        self::assertResponseIsSuccessful();
        $row = $this->client->getCrawler()->filter('#promo-list tr[data-code="PHPU20"]');
        self::assertStringContainsString('20% off', $row->text());
        self::assertStringContainsString('₦100', $row->text(), 'discount given');
        self::assertStringContainsString('₦400', $row->text(), 'paid with the code');
        self::assertStringContainsString('Active', $row->text());
        $this->client->request('GET', '/payments');
        self::assertSelectorTextContains('body', 'PHPU20 −₦100');
    }

    public function testAmountCodeNeverGoesBelowTheMinimum(): void
    {
        $this->addCode('PHPU-BIG', PromoCodes::AMOUNT, 60000);
        $this->mockPaystack();
        $payment = $this->buy('PHPU-BIG');

        self::assertSame(PromoCodes::MIN_PRICE_KOBO, (int) $payment['amount_kobo']);
        self::assertSame(50000 - PromoCodes::MIN_PRICE_KOBO, (int) $payment['discount_kobo']);
    }

    public function testCodesThatCannotBeUsed(): void
    {
        $this->addCode('PHPU-OK', PromoCodes::PERCENT, 10);
        $this->addCode('PHPU-OFF', PromoCodes::PERCENT, 10, ['active' => false]);
        $this->addCode('PHPU-SOON', PromoCodes::PERCENT, 10, ['starts_at' => '2099-01-01 00:00:00']);
        $this->addCode('PHPU-OLD', PromoCodes::PERCENT, 10, ['ends_at' => '2020-01-01 00:00:00']);
        $this->addCode('PHPU-WEEK', PromoCodes::PERCENT, 10, ['plan_id' => $this->otherPlanId]);
        $this->mockPaystack();

        foreach ([
            'NOPE'      => "We don't know that promo code",
            'PHPU-OFF'  => "We don't know that promo code",
            'PHPU-SOON' => "can't be used yet",
            'PHPU-OLD'  => 'has ended',
            'PHPU-WEEK' => 'for a different plan',
        ] as $code => $message) {
            self::assertNull($this->buy($code), $code . ' starts no payment');
            self::assertResponseStatusCodeSame(400);
            self::assertSelectorTextContains('.payment', $message);
        }
        self::assertSame([], MockPaymentApi::$requests, 'nothing was sent to Paystack');

        // The plan-only code works on its own plan
        $payment = $this->buy('PHPU-WEEK', $this->otherPlanId);
        self::assertSame(180000, (int) $payment['amount_kobo']);
    }

    public function testUseLimitCountsPaidAndRecentlyStartedPayments(): void
    {
        $this->addCode('PHPU-ONCE', PromoCodes::AMOUNT, 5000, ['max_uses' => 2]);
        $this->mockPaystack();
        $first = $this->buy('PHPU-ONCE');
        $this->client->request('GET', '/uam/pay/' . $first['reference']);
        self::assertSame('paid', $this->payments()->payment($first['reference'])['status']);

        // Started, not paid: holds the last use for 30 minutes
        $second = $this->buy('PHPU-ONCE');
        self::assertSame('pending', $second['status']);
        self::assertSame($second['reference'], $this->buy('PHPU-ONCE')['reference'], 'no third payment while the second is pending');
        self::assertSelectorTextContains('.payment', 'used up');

        // An abandoned payment frees its use after 30 minutes
        $this->db->update('payment', ['created_at' => date('Y-m-d H:i:s', time() - 31 * 60)], ['reference' => $second['reference']]);
        $third = $this->buy('PHPU-ONCE');
        self::assertNotSame($second['reference'], $third['reference']);
        self::assertSame(45000, (int) $third['amount_kobo']);

        $now = OpeningHours::serverNow();
        self::assertSame(2, $this->promos()->usesHeld('PHPU-ONCE', $now));
    }

    public function testAdminCreatesAndEditsACode(): void
    {
        $this->login();
        $crawler = $this->client->request('GET', '/payments/promo-codes/new');
        self::assertResponseIsSuccessful();
        $form = $crawler->filter('#promo-form')->form();
        $this->client->submit($form, [
            'code' => 'phpu weekend', 'kind' => 'amount', 'value' => '1,000', 'plan' => (string) $this->otherPlanId,
            'starts' => '2026-12-24T18:00', 'ends' => '2026-12-27T23:59', 'max_uses' => '50', 'note' => 'Christmas poster',
        ]);
        self::assertResponseRedirects('/payments/promo-codes');
        $saved = $this->promos()->byCode('PHPUWEEKEND');
        self::assertSame('amount', $saved['kind']);
        self::assertSame(100000, (int) $saved['value']);
        self::assertSame($this->otherPlanId, (int) $saved['plan_id']);
        self::assertSame('2026-12-24 18:00:00', $saved['starts_at']);
        self::assertSame('2026-12-27 23:59:00', $saved['ends_at']);
        self::assertSame(50, (int) $saved['max_uses']);
        self::assertSame(1, (int) $saved['active']);

        // Edit: switch it off
        $crawler = $this->client->request('GET', '/payments/promo-codes/' . $saved['id'] . '/edit');
        self::assertSame('1000', $crawler->filter('#promo-value')->attr('value'));
        self::assertSame('2026-12-24T18:00', $crawler->filter('#promo-starts')->attr('value'));
        $form = $crawler->filter('#promo-form')->form();
        $form['active']->untick();
        $this->client->submit($form);
        self::assertResponseRedirects('/payments/promo-codes');
        self::assertSame(0, (int) $this->promos()->byCode('PHPUWEEKEND')['active']);
        $this->client->followRedirect();
        self::assertSelectorTextContains('#promo-list tr[data-code="PHPUWEEKEND"]', 'Switched off');
    }

    public function testAdminFormValidation(): void
    {
        $this->addCode('PHPU-TAKEN', PromoCodes::PERCENT, 10);
        $this->login();
        $crawler = $this->client->request('GET', '/payments/promo-codes/new');
        $form = $crawler->filter('#promo-form')->form();

        foreach ([
            [['code' => 'x!'], 'The code must be 3 to 32'],
            [['code' => 'phpu-taken'], 'already uses that code'],
            [['code' => 'PHPU-A', 'kind' => 'percent', 'value' => '95'], 'from 1 to 90'],
            [['code' => 'PHPU-A', 'kind' => 'amount', 'value' => 'ten'], 'Enter a naira amount'],
            [['code' => 'PHPU-A', 'value' => '10', 'starts' => '2026-12-27T00:00', 'ends' => '2026-12-24T00:00'], 'end must be after the start'],
            [['code' => 'PHPU-A', 'value' => '10', 'max_uses' => '0'], 'whole number from 1'],
        ] as [$values, $message]) {
            $this->client->submit($form, $values + ['code' => '', 'kind' => 'percent', 'value' => '', 'starts' => '', 'ends' => '', 'max_uses' => '']);
            self::assertResponseIsSuccessful();
            self::assertSelectorTextContains('.alert-danger', $message);
        }
        self::assertNull($this->promos()->byCode('PHPU-A'));

        // A tampered plan id is refused
        $this->client->request('POST', '/payments/promo-codes/new', [
            '_token' => $form['_token']->getValue(), 'code' => 'PHPU-A', 'kind' => 'percent', 'value' => '10', 'plan' => '999999',
        ]);
        self::assertSelectorTextContains('.alert-danger', 'Choose a plan');
    }

    public function testCashiersCannotManageCodes(): void
    {
        $this->login(self::STAFF);
        $this->client->request('GET', '/payments/promo-codes');
        self::assertResponseStatusCodeSame(403);
    }
}
