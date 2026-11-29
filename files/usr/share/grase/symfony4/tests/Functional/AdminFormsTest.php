<?php

namespace App\Tests\Functional;

use App\Entity\Radmin\User as AdminUser;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Submitting the admin forms an operator uses first (new group, new user)
 * must save the record, not return a 500.
 */
class AdminFormsTest extends WebTestCase
{
    private const ADMIN = 'phpunit-forms';
    private const NEW_USER = 'phpunit-newuser';
    private const NEW_GROUP = 'PHPUnit Test Group';

    private KernelBrowser $client;
    private Connection $db;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->catchExceptions(false);
        $this->db = static::getContainer()->get('doctrine.dbal.default_connection');
        try {
            $this->db->executeQuery('SELECT 1 FROM auth LIMIT 1');
        } catch (\Throwable $e) {
            self::markTestSkipped('Test database not available: ' . $e->getMessage());
        }
        $this->cleanup();
        $this->db->insert('auth', ['username' => self::ADMIN, 'password' => 'unused', 'role' => 'ROLE_SUPERADMIN']);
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
        foreach (['radusergroup', 'radcheck', 'radreply'] as $table) {
            $this->db->delete($table, ['UserName' => self::NEW_USER]);
        }
        $this->db->delete('users', ['username' => self::NEW_USER]);
        $groupId = $this->db->fetchOne('SELECT id FROM `groups` WHERE name = ?', [self::NEW_GROUP]);
        if ($groupId !== false) {
            $this->db->delete('radgroupcheck', ['GroupName' => $groupId]);
            $this->db->delete('radgroupreply', ['GroupName' => $groupId]);
            $this->db->delete('groups', ['id' => $groupId]);
        }
        $this->db->delete('auth', ['username' => self::ADMIN]);
    }

    public function testCreateUserThroughForm(): void
    {
        $crawler = $this->client->request('GET', '/user/new');
        self::assertResponseIsSuccessful();

        $form = $crawler->filter('form[name="user"]')->form();
        $form['user[username]'] = self::NEW_USER;
        $form['user[password]'] = 'testpass123';
        $this->client->submit($form);

        self::assertResponseRedirects('/user/' . self::NEW_USER . '/edit');
        self::assertSame(1, (int) $this->db->fetchOne('SELECT COUNT(*) FROM users WHERE username = ?', [self::NEW_USER]));
        self::assertSame(
            'testpass123',
            $this->db->fetchOne("SELECT Value FROM radcheck WHERE UserName = ? AND Attribute = 'Cleartext-Password'", [self::NEW_USER])
        );
    }

    public function testCreateUserWithLimitsThenEditAndLock(): void
    {
        $crawler = $this->client->request('GET', '/user/new');
        $form = $crawler->filter('form[name="user"]')->form();
        $form['user[username]'] = self::NEW_USER;
        $form['user[password]'] = 'testpass123';
        $form['user[dataLimit][dataLimitCustom]'] = '50';
        $form['user[timeLimit][timeLimitCustom]'] = '10';
        $this->client->submit($form);
        self::assertResponseRedirects('/user/' . self::NEW_USER . '/edit');

        $check = fn(string $attribute) => $this->db->fetchOne(
            'SELECT Value FROM radcheck WHERE UserName = ? AND Attribute = ?',
            [self::NEW_USER, $attribute]
        );
        self::assertNotFalse($check('Max-Octets'), 'data limit saved');
        self::assertNotFalse($check('Max-All-Session'), 'time limit saved');

        // Edit: change the password and lock the account
        $crawler = $this->client->request('GET', '/user/' . self::NEW_USER . '/edit');
        self::assertResponseIsSuccessful();
        $form = $crawler->filter('form[name="user"]')->form();
        $form['user[password]'] = 'newpass456';
        $form['user[lockMessage]'] = 'Locked by test';
        $this->client->submit($form);
        self::assertLessThan(400, $this->client->getResponse()->getStatusCode());
        self::assertSame('newpass456', $check('Cleartext-Password'));
        // FreeRADIUS matches Auth-Type values case-insensitively; 'reject' locks the account
        self::assertSame('reject', strtolower((string) $check('Auth-Type')));
    }

    public function testCreateGroupThroughForm(): void
    {
        $crawler = $this->client->request('GET', '/groups/');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('a[href$="/group/new"]');

        $crawler = $this->client->request('GET', '/group/new');
        self::assertResponseIsSuccessful();
        $form = $crawler->filter('form[name="group"]')->form();
        $form['group[name]'] = self::NEW_GROUP;
        $this->client->submit($form);

        self::assertResponseRedirects('/groups/');
        self::assertSame(1, (int) $this->db->fetchOne('SELECT COUNT(*) FROM `groups` WHERE name = ?', [self::NEW_GROUP]));
    }

    public function testNewUserInheritsGroupLimits(): void
    {
        $crawler = $this->client->request('GET', '/group/new');
        $form = $crawler->filter('form[name="group"]')->form();
        $form['group[name]'] = self::NEW_GROUP;
        $form['group[maxOctets]'] = '50';   // MiB
        $form['group[maxSeconds]'] = '10';  // minutes
        $this->client->submit($form);
        self::assertResponseRedirects('/groups/');

        $crawler = $this->client->request('GET', '/user/new');
        $form = $crawler->filter('form[name="user"]')->form();
        $form['user[username]'] = self::NEW_USER;
        $form['user[password]'] = 'testpass123';
        $form['user[primaryGroup]'] = self::NEW_GROUP;   // limits left on "Inherit from Group"
        $this->client->submit($form);
        self::assertResponseRedirects('/user/' . self::NEW_USER . '/edit');

        $check = fn(string $attribute) => $this->db->fetchOne(
            'SELECT Value FROM radcheck WHERE UserName = ? AND Attribute = ?',
            [self::NEW_USER, $attribute]
        );
        self::assertSame((string) (50 * 1024 * 1024), $check('Max-Octets'));
        self::assertSame('600', $check('Max-All-Session'));
    }

    public function testGroupSpeedLimitsGoToRadius(): void
    {
        $crawler = $this->client->request('GET', '/group/new');
        $form = $crawler->filter('form[name="group"]')->form();
        $form['group[name]'] = self::NEW_GROUP;
        $form['group[bandwidthDown]'] = '2000';  // kbps
        $form['group[bandwidthUp]'] = '512';
        $this->client->submit($form);
        self::assertResponseRedirects('/groups/');

        $groupId = (string) $this->db->fetchOne('SELECT id FROM `groups` WHERE name = ?', [self::NEW_GROUP]);
        $reply = fn () => $this->db->fetchAllKeyValue(
            'SELECT Attribute, Value FROM radgroupreply WHERE GroupName = ? ORDER BY Attribute',
            [$groupId]
        );
        self::assertSame(['WISPr-Bandwidth-Max-Down' => '2000000', 'WISPr-Bandwidth-Max-Up' => '512000'], $reply());

        $this->client->request('GET', '/groups/');
        self::assertSelectorTextContains('#groupsTable', '↓ 2 Mbps');
        self::assertSelectorTextContains('#groupsTable', '↑ 512 kbps');

        // Clearing the upload limit removes only that attribute; other replies stay
        $this->db->insert('radgroupreply', ['GroupName' => $groupId, 'Attribute' => 'Session-Timeout', 'op' => ':=', 'Value' => '3600']);
        $this->db->insert('radgroupreply', ['GroupName' => $groupId, 'Attribute' => 'ChilliSpot-Bandwidth-Max-Up', 'op' => '=', 'Value' => '256']);
        $crawler = $this->client->request('GET', "/group/$groupId/edit");
        $form = $crawler->filter('form[name="group"]')->form();
        $form['group[bandwidthUp]'] = '';
        $this->client->submit($form);
        self::assertResponseRedirects('/groups/');
        self::assertSame(['Session-Timeout' => '3600', 'WISPr-Bandwidth-Max-Down' => '2000000'], $reply());
    }

    public function testGroupDeviceLimitGoesToRadius(): void
    {
        $crawler = $this->client->request('GET', '/group/new');
        $form = $crawler->filter('form[name="group"]')->form();
        $form['group[name]'] = self::NEW_GROUP;
        $form['group[maxDevices]'] = '1';
        $this->client->submit($form);
        self::assertResponseRedirects('/groups/');

        $groupId = (string) $this->db->fetchOne('SELECT id FROM `groups` WHERE name = ?', [self::NEW_GROUP]);
        $check = fn () => $this->db->fetchAllAssociative(
            "SELECT Attribute, op, Value FROM radgroupcheck WHERE GroupName = ? AND Attribute = 'Simultaneous-Use'",
            [$groupId]
        );
        self::assertSame([['Attribute' => 'Simultaneous-Use', 'op' => ':=', 'Value' => '1']], $check());
        $this->client->request('GET', '/groups/');
        self::assertSelectorTextContains('#groupsTable', '1 device');

        // Changing it replaces the row; clearing it removes the limit
        $crawler = $this->client->request('GET', "/group/$groupId/edit");
        $form = $crawler->filter('form[name="group"]')->form();
        $form['group[maxDevices]'] = '3';
        $this->client->submit($form);
        self::assertSame('3', $check()[0]['Value']);
        self::assertCount(1, $check());

        $crawler = $this->client->request('GET', "/group/$groupId/edit");
        $form = $crawler->filter('form[name="group"]')->form();
        $form['group[maxDevices]'] = '';
        $this->client->submit($form);
        self::assertSame([], $check());
    }

    public function testGroupDeviceLimitIsValidated(): void
    {
        $crawler = $this->client->request('GET', '/group/new');
        $form = $crawler->filter('form[name="group"]')->form();
        $form['group[name]'] = self::NEW_GROUP;
        $form['group[maxDevices]'] = '500';
        $this->client->submit($form);
        self::assertSame(0, (int) $this->db->fetchOne('SELECT COUNT(*) FROM `groups` WHERE name = ?', [self::NEW_GROUP]));
    }

    public function testGroupSpeedLimitIsValidated(): void
    {
        $crawler = $this->client->request('GET', '/group/new');
        $form = $crawler->filter('form[name="group"]')->form();
        $form['group[name]'] = self::NEW_GROUP;
        $form['group[bandwidthDown]'] = '2';
        $this->client->submit($form);
        self::assertSame(0, (int) $this->db->fetchOne('SELECT COUNT(*) FROM `groups` WHERE name = ?', [self::NEW_GROUP]));
    }

    public function testEditGroupThroughForm(): void
    {
        $groupId = $this->db->fetchOne('SELECT id FROM `groups` ORDER BY id LIMIT 1');
        $crawler = $this->client->request('GET', "/group/$groupId/edit");
        self::assertResponseIsSuccessful();

        $form = $crawler->filter('form[name="group"]')->form();
        $this->client->submit($form);

        $status = $this->client->getResponse()->getStatusCode();
        self::assertLessThan(500, $status, "Saving group $groupId returned $status");
    }

    public function testSaveNetworkSettings(): void
    {
        $crawler = $this->client->request('GET', '/settings/network');
        self::assertResponseIsSuccessful();

        $form = $crawler->filter('form[name="network_settings"]')->form();
        $this->client->submit($form);
        self::assertLessThan(500, $this->client->getResponse()->getStatusCode(), 'saving unchanged network settings');

        $crawler = $this->client->request('GET', '/settings/network');
        $form = $crawler->filter('form[name="network_settings"]')->form();
        $values = $form->getPhpValues();
        $values['network_settings']['dnsServers'] = ['9.9.9.9', '149.112.112.112'];
        $this->client->request('POST', '/settings/network', $values);
        self::assertLessThan(500, $this->client->getResponse()->getStatusCode(), 'saving changed DNS servers');
    }
}
