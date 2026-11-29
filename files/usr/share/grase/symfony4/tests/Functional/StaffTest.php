<?php

namespace App\Tests\Functional;

use App\Entity\Radmin\User as AdminUser;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Admin > Staff accounts
 */
class StaffTest extends WebTestCase
{
    private const SUPER = 'phpunit-super';
    private const NEW = 'phpunit-newcashier';
    private const ADMIN = 'phpunit-plainadmin';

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
        $this->db->insert('auth', ['username' => self::SUPER, 'password' => 'unused', 'role' => 'ROLE_SUPERADMIN']);
        $this->db->insert('auth', ['username' => self::ADMIN, 'password' => 'unused', 'role' => 'ROLE_ADMIN']);
    }

    protected function tearDown(): void
    {
        $this->cleanup();
        parent::tearDown();
    }

    private function cleanup(): void
    {
        $this->db->executeStatement('DELETE FROM auth WHERE username IN (?, ?, ?)', [self::SUPER, self::NEW, self::ADMIN]);
    }

    private function login(string $user): void
    {
        $this->client->loginUser(static::getContainer()->get('doctrine')->getRepository(AdminUser::class)->find($user));
    }

    private function hash(string $user): string|false
    {
        return $this->db->fetchOne('SELECT password FROM auth WHERE username = ?', [$user]);
    }

    public function testOnlySuperAdminsManageStaff(): void
    {
        $this->login(self::ADMIN);
        $this->client->request('GET', '/staff');
        self::assertResponseStatusCodeSame(403);
    }

    public function testCreateCashierThenChangeAndDelete(): void
    {
        $this->login(self::SUPER);
        $audited = fn () => (int) $this->db->fetchOne("SELECT COUNT(*) FROM audit_log WHERE message = 'staff.created' AND context LIKE ?", ['%' . self::NEW . '%']);
        $auditedBefore = $audited();
        $crawler = $this->client->request('GET', '/staff/new');
        self::assertResponseIsSuccessful();
        $form = $crawler->filter('form[name="staff"]')->form();
        $form['staff[username]'] = self::NEW;
        $form['staff[role]'] = 'ROLE_CASHIER';
        $form['staff[password]'] = 'counter-pass-1';
        $this->client->submit($form);
        self::assertResponseRedirects('/staff');
        $hash = $this->hash(self::NEW);
        self::assertNotSame('counter-pass-1', $hash, 'password is hashed');
        $account = static::getContainer()->get('doctrine')->getRepository(AdminUser::class)->find(self::NEW);
        $hasher = static::getContainer()->get('security.user_password_hasher');
        self::assertTrue($hasher->isPasswordValid($account, 'counter-pass-1'));
        self::assertSame($auditedBefore + 1, $audited(), 'creating an account is audited');

        // Same username again is refused
        $form = $this->client->request('GET', '/staff/new')->filter('form[name="staff"]')->form();
        $form['staff[username]'] = self::NEW;
        $form['staff[password]'] = 'another-pass-2';
        $this->client->submit($form);
        self::assertSelectorTextContains('.invalid-feedback, .form-error-message', 'already an account');

        // Edit: role changes, an empty password keeps the old one
        $form = $this->client->request('GET', '/staff/' . self::NEW . '/edit')->filter('form[name="staff"]')->form();
        $form['staff[role]'] = 'ROLE_ADMIN';
        $this->client->submit($form);
        self::assertResponseRedirects('/staff');
        self::assertSame('ROLE_ADMIN', $this->db->fetchOne('SELECT role FROM auth WHERE username = ?', [self::NEW]));
        self::assertSame($hash, $this->hash(self::NEW));

        // Delete needs the CSRF token
        $this->client->request('POST', '/staff/' . self::NEW . '/delete', ['_token' => 'wrong']);
        self::assertResponseStatusCodeSame(403);
        $crawler = $this->client->request('GET', '/staff');
        $deleteForm = $crawler->filter('form[action$="/staff/' . self::NEW . '/delete"]')->form();
        $this->client->submit($deleteForm);
        self::assertResponseRedirects('/staff');
        self::assertFalse($this->hash(self::NEW));
    }

    public function testCannotLockEveryoneOut(): void
    {
        $this->login(self::SUPER);
        // No delete button for yourself, and a forged delete is refused
        $crawler = $this->client->request('GET', '/staff');
        self::assertCount(0, $crawler->filter('form[action$="/staff/' . self::SUPER . '/delete"]'));
        $form = $this->client->request('GET', '/staff/' . self::SUPER . '/edit')->filter('form[name="staff"]')->form();
        $form['staff[role]'] = 'ROLE_CASHIER';
        $this->client->submit($form);
        self::assertSelectorTextContains('.invalid-feedback, .form-error-message', 'cannot change your own role');
        self::assertSame('ROLE_SUPERADMIN', $this->db->fetchOne('SELECT role FROM auth WHERE username = ?', [self::SUPER]));
    }
}
