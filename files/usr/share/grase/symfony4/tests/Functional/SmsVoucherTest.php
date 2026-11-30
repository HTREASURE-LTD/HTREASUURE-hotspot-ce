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
 * Voucher by SMS after payment (Termii, mocked) and Settings > SMS
 */
class SmsVoucherTest extends WebTestCase
{
    private const ADMIN = 'phpunit-sms';
    private const EMAIL = 'sms-buyer@phpunit.test';
    private const PAYSTACK_KEY = 'sk_test_0123456789abcdef0123456789abcdef';
    private const TERMII_KEY = 'TLphpunit0123456789abcdefTermiiKey';
    private const PORTAL_URL = '/uam?res=notyet&challenge=00112233445566778899aabbccddeeff&uamip=10.1.0.1&uamport=3990&mac=AA-BB-CC-DD-EE-02&ip=10.1.0.9';
    private const SEND_URL = 'POST https://api.ng.termii.com/api/sms/send';
    private const SETTINGS = [Setting::PAYMENTS_ENABLED, Setting::PAYMENTS_PAYSTACK_SECRET, Setting::PAYMENTS_FLUTTERWAVE_SECRET,
        Setting::PAYMENTS_FLUTTERWAVE_HASH, Setting::NETWORK_LAN_IP, Setting::SMS_ENABLED, Setting::SMS_TERMII_KEY,
        Setting::SMS_TERMII_SENDER, Setting::SMS_TERMII_CHANNEL, Setting::SMS_TERMII_URL, Setting::SMS_DELIVERY, Setting::SMS_WHATSAPP_FROM];

    private KernelBrowser $client;
    private Connection $db;
    private array $saved = [];
    private int $planId;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->db = static::getContainer()->get('doctrine.dbal.default_connection');
        try {
            $this->db->executeQuery('SELECT phone, sms_status FROM payment LIMIT 1');
        } catch (\Throwable $e) {
            self::markTestSkipped('Test database not available: ' . $e->getMessage());
        }
        MockPaymentApi::reset();
        foreach (self::SETTINGS as $name) {
            $this->saved[$name] = $this->db->fetchOne('SELECT value FROM settings WHERE setting = ?', [$name]);
        }
        $this->cleanup();
        $this->db->insert('auth', ['username' => self::ADMIN, 'password' => 'unused', 'role' => 'ROLE_SUPERADMIN']);
        $this->set(Setting::NETWORK_LAN_IP, '10.1.0.1');
        $this->set(Setting::PAYMENTS_ENABLED, true);
        $this->set(Setting::PAYMENTS_PAYSTACK_SECRET, self::PAYSTACK_KEY);
        $this->set(Setting::PAYMENTS_FLUTTERWAVE_SECRET, '');
        foreach ([Setting::SMS_ENABLED, Setting::SMS_TERMII_KEY, Setting::SMS_TERMII_SENDER, Setting::SMS_TERMII_CHANNEL, Setting::SMS_TERMII_URL, Setting::SMS_DELIVERY, Setting::SMS_WHATSAPP_FROM] as $name) {
            $this->db->delete('settings', ['setting' => $name]);
        }
        $group = static::getContainer()->get('doctrine')->getRepository(Group::class)->findOneBy([], ['id' => 'ASC']);
        $this->planId = static::getContainer()->get(PaymentService::class)->savePlan(null, 'PHPUnit SMS hour', null, 50000, $group, true, 0);

        MockPaymentApi::$routes['POST https://api.paystack.co/transaction/initialize'] = static fn () => [200, [
            'status' => true, 'data' => ['authorization_url' => 'https://checkout.paystack.com/phpunit'],
        ]];
        MockPaymentApi::$routes['GET https://api.paystack.co/transaction/verify/'] = static fn (string $m, string $url) => [200, ['status' => true, 'data' => [
            'id' => 7, 'status' => 'success', 'reference' => rawurldecode(substr($url, strrpos($url, '/') + 1)), 'amount' => 50000, 'currency' => 'NGN',
        ]]];
    }

    protected function tearDown(): void
    {
        $this->cleanup();
        foreach ($this->saved as $name => $value) {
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
        foreach ($this->db->fetchFirstColumn('SELECT username FROM payment WHERE email = ? AND username IS NOT NULL', [self::EMAIL]) as $u) {
            foreach (['radcheck', 'radreply', 'radusergroup'] as $table) {
                $this->db->delete($table, ['UserName' => $u]);
            }
            $this->db->delete('users', ['username' => $u]);
        }
        $this->db->delete('payment', ['email' => self::EMAIL]);
        $this->db->executeStatement('DELETE FROM payment_plan WHERE name LIKE ?', ['PHPUnit SMS%']);
        $this->db->delete('auth', ['username' => self::ADMIN]);
    }

    private function set(string $name, mixed $value): void
    {
        $this->db->delete('settings', ['setting' => $name]);
        $this->db->insert('settings', ['setting' => $name, 'value' => json_encode($value)]);
    }

    private function smsOn(): void
    {
        $this->set(Setting::SMS_ENABLED, true);
        $this->set(Setting::SMS_TERMII_KEY, self::TERMII_KEY);
        $this->set(Setting::SMS_TERMII_SENDER, 'MamaPut');
    }

    private function login(): void
    {
        $this->client->loginUser(static::getContainer()->get('doctrine')->getRepository(AdminUser::class)->find(self::ADMIN));
    }

    /** Pay on the portal (with a phone number if given) and come back paid */
    private function buyAndReturn(?string $phone): array
    {
        $crawler = $this->client->request('GET', self::PORTAL_URL);
        $form = $crawler->filter('form#pay-form')->form();
        $form['email'] = self::EMAIL;
        $form['plan']->select((string) $this->planId);
        if (null !== $phone) {
            $form['phone'] = $phone;
        }
        $this->client->submit($form);
        $reference = $this->db->fetchOne('SELECT reference FROM payment WHERE email = ? ORDER BY id DESC LIMIT 1', [self::EMAIL]);
        self::assertNotFalse($reference);
        $this->client->request('GET', '/uam/pay/' . $reference);
        self::assertResponseIsSuccessful();

        return $this->db->fetchAssociative('SELECT * FROM payment WHERE reference = ?', [$reference]);
    }

    /** @return list<array> requests sent to Termii */
    private function sent(): array
    {
        return array_values(array_filter(MockPaymentApi::$requests, static fn (array $r) => str_contains($r['url'], 'termii.com')));
    }

    public function testVoucherIsTextedOnceAfterPayment(): void
    {
        $this->smsOn();
        MockPaymentApi::$routes[self::SEND_URL] = static fn () => [200, ['message_id' => 'termii-1', 'message' => 'Successfully Sent', 'balance' => 99]];

        $crawler = $this->client->request('GET', self::PORTAL_URL);
        self::assertSelectorExists('#pay-phone');

        $paid = $this->buyAndReturn('0803 123 4567');
        self::assertSame('paid', $paid['status']);
        self::assertSame('2348031234567', $paid['phone']);
        self::assertSame('sent', $paid['sms_status']);
        self::assertSame('termii-1', $paid['sms_message']);
        self::assertSelectorTextContains('#sms-sent', '0803•••4567');

        $sent = $this->sent();
        self::assertCount(1, $sent);
        $password = $this->db->fetchOne("SELECT Value FROM radcheck WHERE UserName = ? AND Attribute = 'Cleartext-Password'", [$paid['username']]);
        self::assertSame('2348031234567', $sent[0]['body']['to']);
        self::assertSame('MamaPut', $sent[0]['body']['from']);
        self::assertSame('dnd', $sent[0]['body']['channel']);
        self::assertSame(self::TERMII_KEY, $sent[0]['body']['api_key']);
        self::assertStringContainsString('Username: ' . $paid['username'] . ' Password: ' . $password, $sent[0]['body']['sms']);
        self::assertMatchesRegularExpression('/^[\x20-\x7E]+$/', $sent[0]['body']['sms'], 'plain ASCII: one SMS');
        self::assertLessThanOrEqual(160, mb_strlen($sent[0]['body']['sms']));

        // Coming back again (or a webhook) sends nothing more
        $this->client->request('GET', '/uam/pay/' . $paid['reference']);
        self::assertCount(1, $this->sent());

        // The payments list shows it; the key is never in the audit log
        $this->login();
        $this->client->request('GET', '/payments');
        self::assertSelectorTextContains('table', 'SMS sent');
        self::assertSame(0, (int) $this->db->fetchOne('SELECT COUNT(*) FROM audit_log WHERE context LIKE ?', ['%' . self::TERMII_KEY . '%']));
    }

    public function testFailedSmsDoesNotStopThePayment(): void
    {
        $this->smsOn();
        MockPaymentApi::$routes[self::SEND_URL] = static fn () => [400, ['message' => 'Insufficient balance']];
        $paid = $this->buyAndReturn('08031234567');
        self::assertSame('paid', $paid['status']);
        self::assertSame('failed', $paid['sms_status']);
        self::assertSame('Termii: Insufficient balance', $paid['sms_message']);
        self::assertSelectorExists('#paid-password');
        self::assertSelectorNotExists('#sms-sent');
    }

    public function testNoPhoneNoSms(): void
    {
        $this->smsOn();
        $paid = $this->buyAndReturn('');
        self::assertSame('paid', $paid['status']);
        self::assertNull($paid['phone']);
        self::assertNull($paid['sms_status']);
        self::assertSame([], $this->sent());
    }

    public function testBadPhoneIsRefused(): void
    {
        $this->smsOn();
        $crawler = $this->client->request('GET', self::PORTAL_URL);
        $form = $crawler->filter('form#pay-form')->form();
        $form['email'] = self::EMAIL;
        $form['phone'] = '12345';
        $this->client->submit($form);
        self::assertResponseStatusCodeSame(400);
        self::assertSelectorTextContains('.payment', 'Nigerian mobile number');
        self::assertFalse($this->db->fetchOne('SELECT 1 FROM payment WHERE email = ?', [self::EMAIL]));
    }

    public function testNoPhoneFieldWhenSmsIsOff(): void
    {
        $this->client->request('GET', self::PORTAL_URL);
        self::assertSelectorExists('#pay-form');
        self::assertSelectorNotExists('#pay-phone');
    }

    public function testSettingsKeyIsWriteOnlyAndTestSends(): void
    {
        $this->login();
        $crawler = $this->client->request('GET', '/settings/sms');
        self::assertResponseIsSuccessful();
        $form = $crawler->filter('#sms-form')->form();
        $form['enabled']->tick();
        $form['key'] = self::TERMII_KEY;
        $form['sender'] = 'MamaPut';
        $form['channel']->select('generic');
        $this->client->submit($form);
        self::assertResponseRedirects('/settings/sms');
        self::assertSame(json_encode(self::TERMII_KEY), $this->db->fetchOne('SELECT value FROM settings WHERE setting = ?', [Setting::SMS_TERMII_KEY]));

        $crawler = $this->client->request('GET', '/settings/sms');
        $html = (string) $this->client->getResponse()->getContent();
        self::assertStringNotContainsString(self::TERMII_KEY, $html);
        self::assertStringContainsString('••••iKey', $html);

        // Saving again with the key field empty keeps it
        $this->client->submit($crawler->filter('#sms-form')->form());
        self::assertSame(json_encode(self::TERMII_KEY), $this->db->fetchOne('SELECT value FROM settings WHERE setting = ?', [Setting::SMS_TERMII_KEY]));

        // A non-Termii address is refused (the key would go there)
        $form = $this->client->request('GET', '/settings/sms')->filter('#sms-form')->form();
        $form['url'] = 'https://evil.example';
        $this->client->submit($form);
        self::assertSelectorTextContains('.alert-danger', 'termii.com');

        // Test SMS
        MockPaymentApi::$routes[self::SEND_URL] = static fn () => [200, ['message_id' => 'termii-test']];
        $form = $this->client->request('GET', '/settings/sms')->filter('#sms-test-form')->form();
        $form['phone'] = '0803 123 4567';
        $this->client->submit($form);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-success', 'Test message sent to 0803•••4567');
        self::assertSame('generic', $this->sent()[0]['body']['channel']);

        // Not in the audit log, not on the Advanced settings page
        self::assertSame(0, (int) $this->db->fetchOne('SELECT COUNT(*) FROM audit_log WHERE context LIKE ?', ['%' . self::TERMII_KEY . '%']));
        $this->client->request('GET', '/settings/advanced/data');
        self::assertStringNotContainsString(self::TERMII_KEY, (string) $this->client->getResponse()->getContent());
    }

    public function testCannotSwitchOnWithoutKey(): void
    {
        $this->login();
        $form = $this->client->request('GET', '/settings/sms')->filter('#sms-form')->form();
        $form['enabled']->tick();
        $form['sender'] = 'MamaPut';
        $this->client->submit($form);
        self::assertSelectorTextContains('.alert-danger', 'enter the API key');
        self::assertFalse($this->db->fetchOne('SELECT value FROM settings WHERE setting = ?', [Setting::SMS_ENABLED]));
    }

    public function testVoucherByWhatsApp(): void
    {
        $this->smsOn();
        $this->set(Setting::SMS_DELIVERY, 'whatsapp');
        $this->set(Setting::SMS_WHATSAPP_FROM, 'MamaPut WA');
        MockPaymentApi::$routes[self::SEND_URL] = static fn () => [200, ['message_id' => 'wa-1']];

        $this->client->request('GET', self::PORTAL_URL);
        self::assertSelectorTextContains('#pay-form', 'on WhatsApp too');

        $paid = $this->buyAndReturn('08031234567');
        self::assertSame('sent', $paid['sms_status']);
        self::assertSame('WhatsApp: wa-1', $paid['sms_message']);
        self::assertSelectorTextContains('#sms-sent', 'on WhatsApp to 0803•••4567');
        $sent = $this->sent();
        self::assertCount(1, $sent);
        self::assertSame('whatsapp', $sent[0]['body']['channel']);
        self::assertSame('MamaPut WA', $sent[0]['body']['from']);
        self::assertSame('2348031234567', $sent[0]['body']['to']);

        $this->login();
        $this->client->request('GET', '/payments');
        self::assertSelectorTextContains('table', 'WhatsApp sent');
    }

    public function testBothChannelsAndOneFails(): void
    {
        $this->smsOn();
        $this->set(Setting::SMS_DELIVERY, 'both');
        $this->set(Setting::SMS_WHATSAPP_FROM, 'MamaPut WA');
        MockPaymentApi::$routes[self::SEND_URL] = static fn (string $m, string $u, array $o) => 'whatsapp' === json_decode($o['body'], true)['channel']
            ? [400, ['message' => 'Device not connected']] : [200, ['message_id' => 'sms-1']];

        $paid = $this->buyAndReturn('08031234567');
        $sent = $this->sent();
        self::assertSame(['dnd', 'whatsapp'], array_map(static fn (array $r) => $r['body']['channel'], $sent));
        self::assertSame(['MamaPut', 'MamaPut WA'], array_map(static fn (array $r) => $r['body']['from'], $sent));
        // One got through: sent, with what happened to each
        self::assertSame('sent', $paid['sms_status']);
        self::assertSame('SMS: sms-1; WhatsApp failed: Termii: Device not connected', $paid['sms_message']);
        self::assertSelectorTextContains('#sms-sent', 'by SMS to 0803•••4567');
        $this->login();
        $this->client->request('GET', '/payments');
        self::assertSelectorTextContains('table', 'SMS sent');
    }

    public function testBothChannelsSent(): void
    {
        $this->smsOn();
        $this->set(Setting::SMS_DELIVERY, 'both');
        $this->set(Setting::SMS_WHATSAPP_FROM, 'MamaPut WA');
        MockPaymentApi::$routes[self::SEND_URL] = static fn (string $m, string $u, array $o) => [200, ['message_id' => json_decode($o['body'], true)['channel'] . '-1']];
        $paid = $this->buyAndReturn('08031234567');
        self::assertSame('SMS: dnd-1; WhatsApp: whatsapp-1', $paid['sms_message']);
        self::assertSelectorTextContains('#sms-sent', 'by SMS and WhatsApp to');
        $this->login();
        $this->client->request('GET', '/payments');
        self::assertSelectorTextContains('table', 'SMS + WhatsApp sent');
    }

    public function testWhatsAppSettings(): void
    {
        $this->login();
        $form = $this->client->request('GET', '/settings/sms')->filter('#sms-form')->form();
        $form['enabled']->tick();
        $form['key'] = self::TERMII_KEY;
        $form['delivery']->select('whatsapp');
        $this->client->submit($form);
        self::assertSelectorTextContains('.alert-danger', 'WhatsApp device name');

        $form['whatsapp'] = 'Bad<name>';
        $this->client->submit($form);
        self::assertSelectorTextContains('.alert-danger', 'only have letters');

        // WhatsApp alone needs no SMS sender ID
        $form['whatsapp'] = 'MamaPut WA';
        $this->client->submit($form);
        self::assertResponseRedirects('/settings/sms');
        self::assertSame('"whatsapp"', $this->db->fetchOne('SELECT value FROM settings WHERE setting = ?', [Setting::SMS_DELIVERY]));

        MockPaymentApi::$routes[self::SEND_URL] = static fn () => [200, ['message_id' => 'wa-test']];
        $form = $this->client->request('GET', '/settings/sms')->filter('#sms-test-form')->form();
        $form['phone'] = '0803 123 4567';
        $this->client->submit($form);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-success', 'Test message sent');
        self::assertSame('whatsapp', $this->sent()[0]['body']['channel']);
        self::assertSame('MamaPut WA', $this->sent()[0]['body']['from']);
    }
}
