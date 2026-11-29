<?php

namespace App\Tests\Functional;

use App\Entity\Radmin\User as AdminUser;
use App\Entity\Setting;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Settings > Announcement and the banner on the login page
 */
class AnnouncementTest extends WebTestCase
{
    private const SUPER = 'phpunit-an-super';
    private const ADMIN = 'phpunit-an-admin';
    private const PORTAL_URL = '/uam?res=notyet&challenge=00112233445566778899aabbccddeeff&uamip=10.1.0.1&uamport=3990';

    private KernelBrowser $client;
    private Connection $db;
    private mixed $saved = false;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->db = static::getContainer()->get('doctrine.dbal.default_connection');
        try {
            $this->db->executeQuery('SELECT 1 FROM settings LIMIT 1');
        } catch (\Throwable $e) {
            self::markTestSkipped('Test database not available: ' . $e->getMessage());
        }
        $this->saved = $this->db->fetchOne('SELECT value FROM settings WHERE setting = ?', [Setting::PORTAL_ANNOUNCEMENT]);
        $this->cleanup();
        $this->db->insert('auth', ['username' => self::SUPER, 'password' => 'unused', 'role' => 'ROLE_SUPERADMIN']);
        $this->db->insert('auth', ['username' => self::ADMIN, 'password' => 'unused', 'role' => 'ROLE_ADMIN']);
    }

    protected function tearDown(): void
    {
        $this->cleanup();
        if (false !== $this->saved) {
            $this->db->insert('settings', ['setting' => Setting::PORTAL_ANNOUNCEMENT, 'value' => $this->saved]);
        }
        parent::tearDown();
    }

    private function cleanup(): void
    {
        $this->db->executeStatement('DELETE FROM auth WHERE username IN (?, ?)', [self::SUPER, self::ADMIN]);
        $this->db->delete('settings', ['setting' => Setting::PORTAL_ANNOUNCEMENT]);
    }

    private function save(array $values): void
    {
        $this->client->loginUser(static::getContainer()->get('doctrine')->getRepository(AdminUser::class)->find(self::SUPER));
        $form = $this->client->request('GET', '/settings/announcement')->filter('#announcement-form')->form();
        foreach ($values as $field => $value) {
            if (is_bool($value)) {
                $value ? $form[$field]->tick() : $form[$field]->untick();
            } elseif ('style' === $field) {
                $form[$field]->select($value);
            } else {
                $form[$field] = $value;
            }
        }
        $this->client->submit($form);
    }

    public function testShownOnThePortal(): void
    {
        $this->save(['enabled' => true, 'text' => "Weekend 2 GB now ₦800\n<b>this weekend only</b>", 'style' => 'info']);
        self::assertResponseRedirects('/settings/announcement');
        $this->client->followRedirect();
        self::assertSelectorTextContains('#announcement-state', 'Showing now');

        $this->client->request('GET', self::PORTAL_URL);
        self::assertSelectorExists('#portal-announcement.portal__notice--info');
        self::assertSelectorTextContains('#portal-announcement', 'Weekend 2 GB now ₦800');
        $html = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('&lt;b&gt;this weekend only&lt;/b&gt;', $html, 'shown as text, not HTML');
        self::assertStringContainsString('₦800<br />', $html);

        // Same text in another language
        $this->client->request('GET', self::PORTAL_URL . '&lang=yo');
        self::assertSelectorTextContains('#portal-announcement', 'Weekend 2 GB now ₦800');

        $this->save(['enabled' => false]);
        $this->client->request('GET', self::PORTAL_URL);
        self::assertSelectorNotExists('#portal-announcement');
    }

    public function testDates(): void
    {
        $tomorrow = (new \DateTimeImmutable('tomorrow'))->format('Y-m-d');
        $this->save(['enabled' => true, 'text' => 'Opening offer', 'from' => $tomorrow, 'to' => '']);
        $this->client->followRedirect();
        self::assertSelectorTextContains('#announcement-state', 'Starts');
        $this->client->request('GET', self::PORTAL_URL);
        self::assertSelectorNotExists('#portal-announcement');

        $yesterday = (new \DateTimeImmutable('yesterday'))->format('Y-m-d');
        $this->save(['enabled' => true, 'text' => 'Old offer', 'from' => '', 'to' => $yesterday]);
        $this->client->followRedirect();
        self::assertSelectorTextContains('#announcement-state', 'Ended');

        $this->save(['enabled' => true, 'text' => 'Bad', 'from' => $tomorrow, 'to' => $yesterday]);
        self::assertSelectorTextContains('.alert-danger', 'before the first day');
    }

    public function testValidation(): void
    {
        $this->save(['enabled' => true, 'text' => '']);
        self::assertSelectorTextContains('.alert-danger', 'Write a message');
        self::assertFalse($this->db->fetchOne('SELECT value FROM settings WHERE setting = ?', [Setting::PORTAL_ANNOUNCEMENT]));
    }

    public function testOnlySuperAdmins(): void
    {
        $this->client->loginUser(static::getContainer()->get('doctrine')->getRepository(AdminUser::class)->find(self::ADMIN));
        $this->client->request('GET', '/settings/announcement');
        self::assertResponseStatusCodeSame(403);
    }
}
