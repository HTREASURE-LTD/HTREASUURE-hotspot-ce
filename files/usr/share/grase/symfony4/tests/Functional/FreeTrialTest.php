<?php

namespace App\Tests\Functional;

use App\Entity\Radmin\User as AdminUser;
use App\Entity\Setting;
use App\Util\FreeTrial;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Settings > Free trial, and the portal's "Try free" box
 */
class FreeTrialTest extends WebTestCase
{
    private const SUPER = 'phpunit-ft-super';
    private const ADMIN = 'phpunit-ft-admin';
    private const PORTAL_URL = '/uam?res=notyet&challenge=00112233445566778899aabbccddeeff&uamip=10.1.0.1&uamport=3990';
    private const SETTINGS = [Setting::AUTO_CREATE_GROUP, Setting::AUTO_CREATE_PASSWORD, Setting::FREE_TRIAL_MINUTES];

    private KernelBrowser $client;
    private Connection $db;
    private array $saved = [];

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->db = static::getContainer()->get('doctrine.dbal.default_connection');
        try {
            $this->db->executeQuery('SELECT 1 FROM radgroupcheck LIMIT 1');
        } catch (\Throwable $e) {
            self::markTestSkipped('Test database not available: ' . $e->getMessage());
        }
        foreach (self::SETTINGS as $name) {
            $this->saved[$name] = $this->db->fetchOne('SELECT value FROM settings WHERE setting = ?', [$name]);
        }
        $this->cleanup();
        $this->db->insert('auth', ['username' => self::SUPER, 'password' => 'unused', 'role' => 'ROLE_SUPERADMIN']);
        $this->db->insert('auth', ['username' => self::ADMIN, 'password' => 'unused', 'role' => 'ROLE_ADMIN']);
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
        parent::tearDown();
    }

    private function cleanup(): void
    {
        $this->db->executeStatement('DELETE FROM auth WHERE username IN (?, ?)', [self::SUPER, self::ADMIN]);
        $id = $this->groupId();
        if (null !== $id) {
            $this->db->delete('radgroupcheck', ['GroupName' => $id]);
            $this->db->delete('radgroupreply', ['GroupName' => $id]);
            $this->db->delete('groups', ['id' => $id]);
        }
        foreach (self::SETTINGS as $name) {
            $this->db->delete('settings', ['setting' => $name]);
        }
    }

    private function groupId(): ?string
    {
        $id = $this->db->fetchOne('SELECT id FROM `groups` WHERE name = ?', [FreeTrial::GROUP_NAME]);

        return false === $id ? null : (string) $id;
    }

    private function setting(string $name): mixed
    {
        $raw = $this->db->fetchOne('SELECT value FROM settings WHERE setting = ?', [$name]);

        return false === $raw ? null : json_decode($raw, true);
    }

    private function save(array $values): void
    {
        $this->client->loginUser(static::getContainer()->get('doctrine')->getRepository(AdminUser::class)->find(self::SUPER));
        $crawler = $this->client->request('GET', '/settings/free-trial');
        self::assertResponseIsSuccessful();
        $form = $crawler->filter('#free-trial-form')->form();
        foreach ($values as $field => $value) {
            if (is_bool($value)) {
                $value ? $form[$field]->tick() : $form[$field]->untick();
            } else {
                $form[$field] = (string) $value;
            }
        }
        $this->client->submit($form);
    }

    public function testTurnOnSetsUpTheGroupAndThePortal(): void
    {
        $this->save(['enabled' => true, 'minutes' => 15, 'down' => 1000, 'up' => 256]);
        self::assertResponseRedirects('/settings/free-trial');

        $id = $this->groupId();
        self::assertNotNull($id);
        self::assertSame(
            [['Attribute' => 'Max-Daily-Session', 'op' => ':=', 'Value' => '900']],
            $this->db->fetchAllAssociative("SELECT Attribute, op, Value FROM radgroupcheck WHERE GroupName = ? AND Attribute = 'Max-Daily-Session'", [$id])
        );
        self::assertSame(
            ['WISPr-Bandwidth-Max-Down' => '1000000', 'WISPr-Bandwidth-Max-Up' => '256000'],
            $this->db->fetchAllKeyValue('SELECT Attribute, Value FROM radgroupreply WHERE GroupName = ? ORDER BY Attribute', [$id])
        );
        self::assertSame(FreeTrial::GROUP_NAME, $this->setting(Setting::AUTO_CREATE_GROUP));
        self::assertMatchesRegularExpression('/^[0-9a-f]{24}$/', (string) $this->setting(Setting::AUTO_CREATE_PASSWORD));

        $this->client->request('GET', self::PORTAL_URL);
        self::assertSelectorTextContains('#free-form', 'Try free for 15 minutes');
        self::assertSelectorExists('#trial-hint');

        // Change the minutes: one row, new value; the same group is reused
        $this->save(['enabled' => true, 'minutes' => 30, 'down' => '', 'up' => '']);
        self::assertSame($id, $this->groupId());
        self::assertSame(['1800'], $this->db->fetchFirstColumn("SELECT Value FROM radgroupcheck WHERE GroupName = ? AND Attribute = 'Max-Daily-Session'", [$id]));
        self::assertSame([], $this->db->fetchAllKeyValue('SELECT Attribute, Value FROM radgroupreply WHERE GroupName = ?', [$id]));
    }

    public function testTurnOffRemovesTheFreeLogin(): void
    {
        $this->save(['enabled' => true, 'minutes' => 15]);
        $this->save(['enabled' => false, 'minutes' => 15]);
        self::assertSame('', $this->setting(Setting::AUTO_CREATE_GROUP));
        $this->client->request('GET', self::PORTAL_URL);
        self::assertSelectorNotExists('#free-form');
    }

    public function testValidation(): void
    {
        $this->save(['enabled' => true, 'minutes' => 999]);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.alert-danger', '1 to 240 minutes');
        self::assertNull($this->groupId());
    }

    public function testOnlySuperAdmins(): void
    {
        $this->client->loginUser(static::getContainer()->get('doctrine')->getRepository(AdminUser::class)->find(self::ADMIN));
        $this->client->request('GET', '/settings/free-trial');
        self::assertResponseStatusCodeSame(403);
    }
}
