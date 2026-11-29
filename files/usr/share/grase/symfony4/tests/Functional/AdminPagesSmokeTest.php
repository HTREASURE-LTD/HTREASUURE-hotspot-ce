<?php

namespace App\Tests\Functional;

use App\Entity\Radmin\User as AdminUser;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Every admin page must render for a logged-in super admin (no 500s), and
 * hotspot users / groups loaded from the stock install SQL must display.
 */
class AdminPagesSmokeTest extends WebTestCase
{
    private const ADMIN = 'phpunit-smoke';
    private const HOTSPOT_USER = 'phpunit-hotspot';

    private KernelBrowser $client;
    private Connection $db;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->db = static::getContainer()->get('doctrine.dbal.default_connection');
        try {
            $this->db->executeQuery('SELECT 1 FROM auth LIMIT 1');
        } catch (\Throwable $e) {
            self::markTestSkipped('Test database not available: ' . $e->getMessage());
        }
        $this->cleanup();
        $this->db->insert('auth', ['username' => self::ADMIN, 'password' => 'unused', 'role' => 'ROLE_SUPERADMIN']);
        $groupId = $this->db->fetchOne('SELECT id FROM `groups` ORDER BY id LIMIT 1');
        $this->db->insert('users', ['username' => self::HOTSPOT_USER, 'comment' => '<script>alert(1)</script>']);
        $this->db->insert('radcheck', ['UserName' => self::HOTSPOT_USER, 'Attribute' => 'Cleartext-Password', 'op' => ':=', 'Value' => 'secret']);
        $this->db->insert('radusergroup', ['UserName' => self::HOTSPOT_USER, 'GroupName' => $groupId, 'priority' => 1]);

        $admin = static::getContainer()->get('doctrine')->getRepository(AdminUser::class)->find(self::ADMIN);
        $this->client->loginUser($admin);
    }

    protected function tearDown(): void
    {
        $this->cleanup();
        parent::tearDown();
    }

    private function cleanup(): void
    {
        $this->db->delete('radusergroup', ['UserName' => self::HOTSPOT_USER]);
        $this->db->delete('radcheck', ['UserName' => self::HOTSPOT_USER]);
        $this->db->delete('users', ['username' => self::HOTSPOT_USER]);
        $this->db->delete('auth', ['username' => self::ADMIN]);
    }

    public static function pages(): iterable
    {
        yield 'dashboard' => ['/'];
        yield 'users' => ['/users'];
        yield 'new user' => ['/user/new'];
        yield 'edit user' => ['/user/' . self::HOTSPOT_USER . '/edit'];
        yield 'groups' => ['/groups/'];
        yield 'new group' => ['/group/new'];
        yield 'sessions' => ['/session'];
        yield 'dhcp leases' => ['/leases'];
        yield 'audit log' => ['/audit'];
        yield 'network settings' => ['/settings/network'];
        yield 'advanced settings' => ['/settings/advanced'];
        yield 'advanced settings data' => ['/settings/advanced/data'];
        yield 'vouchers' => ['/vouchers'];
        yield 'new voucher batch' => ['/vouchers/new'];
        yield 'reports' => ['/reports'];
        yield 'payments' => ['/payments'];
        yield 'staff' => ['/staff'];
        yield 'free trial' => ['/settings/free-trial'];
        yield 'two-step login' => ['/account/two-step'];
        yield 'site visits' => ['/site-visits'];
        yield 'walled garden' => ['/settings/walled-garden'];
        yield 'blocked sites' => ['/settings/blocked-sites'];
        yield 'new staff' => ['/staff/new'];
        yield 'payment plans' => ['/payments/plans'];
        yield 'new payment plan' => ['/payments/plans/new'];
        yield 'payment settings' => ['/settings/payments'];
        yield 'reports 7 days' => ['/reports?days=7'];
        yield 'portal settings' => ['/settings/portal'];
        yield 'js routing' => ['/js/routing.json'];
    }

    #[DataProvider('pages')]
    public function testPageRenders(string $url): void
    {
        $this->client->request('GET', $url);
        $status = $this->client->getResponse()->getStatusCode();
        self::assertLessThan(500, $status, "$url returned $status: " . $this->client->getResponse()->headers->get('X-Debug-Exception'));
        self::assertTrue($this->client->getResponse()->isSuccessful(), "$url returned $status");

        // No untranslated message keys or extractor placeholders visible on the page
        if (str_contains((string) $this->client->getResponse()->headers->get('Content-Type'), 'html')) {
            $text = $this->client->getCrawler()->filter('body')->each(
                static fn ($body) => preg_replace('#<script\b.*?</script>#is', '', $body->html())
            )[0] ?? '';
            $text = strip_tags($text);
            self::assertDoesNotMatchRegularExpression('/(?<![\w\/.])(grase|admin|portal|login|vouchers|reports|payments|staff|free_trial|health|site_visits|walled_garden|blocked_sites)\.[a-z][\w-]*\.[\w.%-]+/', $text, "$url shows an untranslated key");
            self::assertStringNotContainsString('__grase', $text, "$url shows a translation placeholder");
        }
    }

    public function testGroupEditPageRenders(): void
    {
        $groupId = $this->db->fetchOne('SELECT id FROM `groups` ORDER BY id LIMIT 1');
        $this->client->request('GET', "/group/$groupId/edit");
        self::assertResponseIsSuccessful();
    }

    public function testUserDataIsEscaped(): void
    {
        $this->client->request('GET', '/users');
        self::assertResponseIsSuccessful();
        $html = $this->client->getResponse()->getContent();
        self::assertStringContainsString(self::HOTSPOT_USER, $html);
        self::assertStringNotContainsString('<script>alert(1)</script>', $html);
    }

    public function testSearchFindsUser(): void
    {
        $this->client->request('POST', '/search', ['search' => 'phpunit-hot']);
        self::assertResponseIsSuccessful();
        self::assertStringContainsString(self::HOTSPOT_USER, $this->client->getResponse()->getContent());
    }

    public function testAdvancedSettingsDataIsEscapedJson(): void
    {
        $this->client->request('GET', '/settings/advanced/data');
        self::assertResponseIsSuccessful();
        $rows = json_decode($this->client->getResponse()->getContent(), true);
        self::assertIsArray($rows);
        self::assertNotEmpty($rows);
        foreach ($rows as $row) {
            self::assertStringNotContainsString('<', $row['value']);
        }
    }

    public function testSessionLogoutRequiresPost(): void
    {
        $this->client->request('GET', '/session/logoutmac');
        self::assertResponseStatusCodeSame(405);
    }
}
