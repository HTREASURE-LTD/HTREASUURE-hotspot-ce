<?php

namespace App\Tests\Functional;

use App\Entity\Radmin\User as AdminUser;
use App\Security\Totp;
use App\Security\TwoStep;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Two-step login for staff, through the real password login
 */
class TwoStepTest extends WebTestCase
{
    private const SUPER = 'phpunit-ts-super';
    private const CASHIER = 'phpunit-ts-cashier';
    private const PASSWORD = 'Ts-Test-Pass-41z';

    private KernelBrowser $client;
    private Connection $db;
    private int $time = 1900000000;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->db = static::getContainer()->get('doctrine.dbal.default_connection');
        try {
            $this->db->executeQuery('SELECT 1 FROM staff_two_step LIMIT 1');
        } catch (\Throwable $e) {
            self::markTestSkipped('Test database not available: ' . $e->getMessage());
        }
        $this->cleanup();
        $hasher = static::getContainer()->get('security.user_password_hasher');
        foreach ([self::SUPER => 'ROLE_SUPERADMIN', self::CASHIER => 'ROLE_CASHIER'] as $user => $role) {
            $account = new AdminUser();
            $hash = $hasher->hashPassword($account, self::PASSWORD);
            $this->db->insert('auth', ['username' => $user, 'password' => $hash, 'role' => $role]);
        }
        TwoStep::$now = $this->time;
    }

    protected function tearDown(): void
    {
        TwoStep::$now = null;
        $this->cleanup();
        parent::tearDown();
    }

    private function cleanup(): void
    {
        $this->db->executeStatement('DELETE FROM auth WHERE username IN (?, ?)', [self::SUPER, self::CASHIER]);
        $this->db->executeStatement('DELETE FROM staff_two_step WHERE username IN (?, ?)', [self::SUPER, self::CASHIER]);
        $this->db->executeStatement("DELETE FROM settings WHERE setting = 'twoStepRequired'");
    }

    private function passwordLogin(string $user): void
    {
        $this->client->request('GET', '/logout');
        $crawler = $this->client->request('GET', '/login');
        $form = $crawler->filter('form')->form(['_username' => $user, '_password' => self::PASSWORD]);
        $this->client->submit($form);
        self::assertResponseRedirects();
    }

    private function tick(int $steps = 1): void
    {
        $this->time += 30 * $steps;
        TwoStep::$now = $this->time;
    }

    /** Set up two-step login through the account page; returns [secret, recovery codes] */
    private function enable(string $user): array
    {
        $this->passwordLogin($user);
        $crawler = $this->client->request('GET', '/account/two-step');
        self::assertResponseIsSuccessful();
        $this->client->submit($crawler->filter('#two-step-start')->form());
        $crawler = $this->client->followRedirect();
        self::assertCount(1, $crawler->filter('#two-step-qr svg'));
        $secret = str_replace(' ', '', $crawler->filter('#two-step-secret')->text());

        $form = $crawler->filter('#two-step-confirm')->form(['code' => '000000']);
        $this->client->submit($form);
        $crawler = $this->client->followRedirect();
        self::assertStringContainsString('not right', $crawler->filter('body')->text());

        $form = $crawler->filter('#two-step-confirm')->form(['code' => Totp::code($secret, Totp::step($this->time))]);
        $crawler = $this->client->submit($form);
        $codes = $crawler->filter('#recovery-codes li')->each(static fn ($li) => $li->text());
        self::assertCount(TwoStep::RECOVERY_CODES, $codes);
        self::assertStringNotContainsString($secret, (string) $this->db->fetchOne('SELECT secret FROM staff_two_step WHERE username = ?', [$user]), 'stored encrypted');

        return [$secret, $codes];
    }

    private function submitCode(string $code): void
    {
        $crawler = $this->client->request('GET', '/login/two-step');
        self::assertResponseIsSuccessful();
        $this->client->submit($crawler->filter('#two-step-form')->form(['code' => $code]));
    }

    public function testLoginWithoutTwoStepIsUnchanged(): void
    {
        $this->passwordLogin(self::SUPER);
        $this->client->request('GET', '/groups/');
        self::assertResponseIsSuccessful();
    }

    public function testCodeIsNeededAfterThePassword(): void
    {
        [$secret] = $this->enable(self::SUPER);

        $this->tick();
        $this->passwordLogin(self::SUPER);
        $this->client->request('GET', '/groups/');
        self::assertResponseRedirects('/login/two-step');

        $this->submitCode('123456');
        self::assertSelectorTextContains('#two-step-error', 'Wrong code. 4 tries left');

        $code = Totp::code($secret, Totp::step($this->time));
        $this->submitCode($code);
        self::assertResponseRedirects('/');
        $this->client->request('GET', '/groups/');
        self::assertResponseIsSuccessful();

        // The same code never works twice
        $this->passwordLogin(self::SUPER);
        $this->submitCode($code);
        self::assertSelectorExists('#two-step-error');
    }

    public function testRecoveryCodeWorksOnce(): void
    {
        [, $codes] = $this->enable(self::SUPER);

        $this->passwordLogin(self::SUPER);
        $this->submitCode(strtoupper(str_replace('-', ' ', $codes[3])));
        self::assertResponseRedirects('/');
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', '7 recovery codes left');

        $this->passwordLogin(self::SUPER);
        $this->submitCode($codes[3]);
        self::assertSelectorExists('#two-step-error');
    }

    public function testFiveWrongCodesLogOut(): void
    {
        $this->enable(self::SUPER);
        $this->passwordLogin(self::SUPER);
        for ($i = 0; $i < 4; $i++) {
            $this->submitCode('000000');
        }
        $this->submitCode('000000');
        self::assertResponseRedirects('/logout');
        $this->client->followRedirect();
        $this->client->request('GET', '/groups/');
        self::assertResponseRedirects();
        self::assertStringContainsString('/login', (string) $this->client->getResponse()->headers->get('Location'));
    }

    public function testRequiredForcesSetupAndSuperadminCanReset(): void
    {
        $this->db->insert('settings', ['setting' => 'twoStepRequired', 'value' => json_encode(true)]);

        // A cashier without it is sent to set it up, and can
        $this->passwordLogin(self::CASHIER);
        $this->client->request('GET', '/vouchers');
        self::assertResponseRedirects('/account/two-step');
        $crawler = $this->client->followRedirect();
        self::assertSelectorExists('#two-step-required-notice');
        $this->enable(self::CASHIER);
        $this->client->request('GET', '/account/two-step');
        self::assertSelectorNotExists('#two-step-disable', 'cannot turn it off while required');

        // Superadmin (set up too, as required) resets the cashier's
        [$secret] = $this->enable(self::SUPER);
        $this->tick();
        $this->passwordLogin(self::SUPER);
        $this->submitCode(Totp::code($secret, Totp::step($this->time)));
        $crawler = $this->client->request('GET', '/staff');
        self::assertStringContainsString('On', $crawler->filter('#staff-table, table')->first()->text());
        $form = $crawler->filter('form[action$="/' . self::CASHIER . '/two-step/reset"]')->form();
        $this->client->submit($form);
        self::assertFalse($this->db->fetchOne('SELECT 1 FROM staff_two_step WHERE username = ?', [self::CASHIER]));
    }

    public function testConsoleResetForLockedOutAdmins(): void
    {
        $this->enable(self::SUPER);
        $app = new \Symfony\Bundle\FrameworkBundle\Console\Application(static::$kernel);
        $tester = new \Symfony\Component\Console\Tester\CommandTester($app->find('grase:two-step:reset'));
        self::assertSame(0, $tester->execute(['username' => self::SUPER]));
        self::assertFalse($this->db->fetchOne('SELECT 1 FROM staff_two_step WHERE username = ?', [self::SUPER]));
        self::assertSame(1, $tester->execute(['username' => self::SUPER]));
    }

    public function testTurningOffNeedsACode(): void
    {
        [$secret] = $this->enable(self::SUPER);
        $crawler = $this->client->request('GET', '/account/two-step');
        $this->client->submit($crawler->filter('#two-step-disable')->form(['code' => '111111']));
        self::assertNotFalse($this->db->fetchOne('SELECT 1 FROM staff_two_step WHERE username = ?', [self::SUPER]));

        $this->tick();
        $crawler = $this->client->request('GET', '/account/two-step');
        $this->client->submit($crawler->filter('#two-step-disable')->form(['code' => Totp::code($secret, Totp::step($this->time))]));
        self::assertFalse($this->db->fetchOne('SELECT 1 FROM staff_two_step WHERE username = ?', [self::SUPER]));
    }
}
