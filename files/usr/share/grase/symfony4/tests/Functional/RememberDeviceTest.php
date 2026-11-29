<?php

namespace App\Tests\Functional;

use App\Entity\Setting;
use App\Util\ChilliSessions;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * "Remember this device": CoovaChilli (faked here) says which device holds the
 * request's IP and whether it is logged in; the phone sends nothing about itself
 */
class RememberDeviceTest extends WebTestCase
{
    private const USER = 'zzrem1';
    private const PASS = 'rem3mber';
    private const MAC = 'AA-BB-CC-00-11-22';
    private const OTHER_MAC = 'AA-BB-CC-00-11-99';
    private const PORTAL_URL = '/uam?res=notyet&challenge=00112233445566778899aabbccddeeff&uamip=10.1.0.1&uamport=3990';
    private const CHALLENGE = '0123456789abcdef0123456789abcdef';

    private KernelBrowser $client;
    private Connection $db;
    private mixed $savedSetting;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->db = static::getContainer()->get('doctrine.dbal.default_connection');
        try {
            $this->db->executeQuery('SELECT 1 FROM remembered_device LIMIT 1');
        } catch (\Throwable $e) {
            self::markTestSkipped('Test database not available: ' . $e->getMessage());
        }
        $this->savedSetting = $this->db->fetchOne('SELECT value FROM settings WHERE setting = ?', [Setting::PORTAL_REMEMBER_DEVICES]);
        $this->db->delete('settings', ['setting' => Setting::PORTAL_REMEMBER_DEVICES]);
        $this->cleanup();
        $this->db->insert('users', ['username' => self::USER, 'comment' => 'remember test']);
        $this->db->insert('radcheck', ['UserName' => self::USER, 'Attribute' => 'Cleartext-Password', 'op' => ':=', 'Value' => self::PASS]);
    }

    protected function tearDown(): void
    {
        ChilliSessions::$override = null;
        $this->cleanup();
        $this->db->delete('settings', ['setting' => Setting::PORTAL_REMEMBER_DEVICES]);
        if (false !== $this->savedSetting) {
            $this->db->insert('settings', ['setting' => Setting::PORTAL_REMEMBER_DEVICES, 'value' => $this->savedSetting]);
        }
        parent::tearDown();
    }

    private function cleanup(): void
    {
        $this->db->executeStatement('DELETE FROM remembered_device WHERE mac IN (?, ?)', [self::MAC, self::OTHER_MAC]);
        $this->db->delete('radcheck', ['UserName' => self::USER]);
        $this->db->delete('users', ['username' => self::USER]);
    }

    /** What CoovaChilli reports for the test client's IP (127.0.0.1) */
    private function chilli(string $mac, bool $loggedIn, ?string $user = null): void
    {
        ChilliSessions::$override = ['sessions' => [[
            'ipAddress' => '127.0.0.1', 'macAddress' => $mac, 'clientState' => $loggedIn ? 1 : 0,
            'session'   => ['userName' => $user],
        ]]];
    }

    private function token(): string
    {
        $crawler = $this->client->request('GET', self::PORTAL_URL);
        self::assertResponseIsSuccessful();

        return json_decode($crawler->filter('#portal-i18n')->text(), true)['device_token'];
    }

    private function post(string $what, array $params = []): array
    {
        $this->client->request('POST', "/uam/device/$what", $params + ['_token' => $this->token()]);

        return json_decode($this->client->getResponse()->getContent(), true);
    }

    public function testRememberThenLogInAgain(): void
    {
        $this->chilli(self::MAC, true, self::USER);
        self::assertSame(['success' => true], $this->post('remember'));
        self::assertSame(self::USER, $this->db->fetchOne('SELECT username FROM remembered_device WHERE mac = ?', [self::MAC]));

        // Later: same phone, not logged in yet
        $this->chilli(self::MAC, false);
        $login = $this->post('login', ['challenge' => self::CHALLENGE]);
        self::assertTrue($login['success']);
        self::assertSame(self::USER, $login['username']);
        self::assertSame(md5("\0" . self::PASS . pack('H32', self::CHALLENGE)), $login['response']);
        self::assertArrayNotHasKey('password', $login, 'the voucher password never goes to the phone');
        self::assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));
    }

    public function testAnotherDeviceGetsNothing(): void
    {
        $this->chilli(self::MAC, true, self::USER);
        $this->post('remember');
        $this->chilli(self::OTHER_MAC, false);
        self::assertSame(['success' => false], $this->post('login', ['challenge' => self::CHALLENGE]));
    }

    public function testOnlyALoggedInDeviceCanBeRemembered(): void
    {
        $this->chilli(self::MAC, false);
        self::assertSame(['success' => false], $this->post('remember'));
        self::assertFalse($this->db->fetchOne('SELECT 1 FROM remembered_device WHERE mac = ?', [self::MAC]));
    }

    public function testExpiredOrDeletedVoucherIsNotUsed(): void
    {
        $this->chilli(self::MAC, true, self::USER);
        $this->post('remember');
        $this->db->update('remembered_device', ['expires_at' => '2020-01-01 00:00:00'], ['mac' => self::MAC]);
        $this->chilli(self::MAC, false);
        self::assertSame(['success' => false], $this->post('login', ['challenge' => self::CHALLENGE]));

        $this->db->update('remembered_device', ['expires_at' => '2099-01-01 00:00:00'], ['mac' => self::MAC]);
        $this->db->delete('radcheck', ['UserName' => self::USER]);
        self::assertSame(['success' => false], $this->post('login', ['challenge' => self::CHALLENGE]));
    }

    public function testForget(): void
    {
        $this->chilli(self::MAC, true, self::USER);
        $this->post('remember');
        self::assertSame(['success' => true], $this->post('forget'));
        $this->chilli(self::MAC, false);
        self::assertSame(['success' => false], $this->post('login', ['challenge' => self::CHALLENGE]));
    }

    public function testNeedsTheTokenAndCanBeSwitchedOff(): void
    {
        $this->chilli(self::MAC, true, self::USER);
        $this->client->request('POST', '/uam/device/remember', ['_token' => 'forged']);
        self::assertResponseStatusCodeSame(400);

        $crawler = $this->client->request('GET', self::PORTAL_URL);
        self::assertSelectorExists('#remember-device[checked]');
        self::assertTrue(json_decode($crawler->filter('#portal-i18n')->text(), true)['remember']);

        $this->db->insert('settings', ['setting' => Setting::PORTAL_REMEMBER_DEVICES, 'value' => json_encode(false)]);
        $crawler = $this->client->request('GET', self::PORTAL_URL);
        self::assertSelectorNotExists('#remember-device');
        self::assertFalse(json_decode($crawler->filter('#portal-i18n')->text(), true)['remember']);
        self::assertSame(['success' => false], $this->post('remember'));
    }
}
