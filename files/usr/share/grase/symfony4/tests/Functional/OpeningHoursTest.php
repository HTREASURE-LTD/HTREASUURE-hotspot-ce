<?php

namespace App\Tests\Functional;

use App\Entity\Radmin\User as AdminUser;
use App\Entity\Setting;
use App\Util\OpeningHours;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Settings > Opening hours: Login-Time on every group, and the portal
 */
class OpeningHoursTest extends WebTestCase
{
    private const SUPER = 'phpunit-oh-super';
    private const ADMIN = 'phpunit-oh-admin';
    private const NEW_GROUP = 'phpunit-oh-group';
    private const PORTAL_URL = '/uam?res=notyet&challenge=00112233445566778899aabbccddeeff&uamip=10.1.0.1&uamport=3990';

    private KernelBrowser $client;
    private Connection $db;
    private mixed $saved = false;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->db = static::getContainer()->get('doctrine.dbal.default_connection');
        try {
            $this->db->executeQuery('SELECT 1 FROM radgroupcheck LIMIT 1');
        } catch (\Throwable $e) {
            self::markTestSkipped('Test database not available: ' . $e->getMessage());
        }
        $this->saved = $this->db->fetchOne('SELECT value FROM settings WHERE setting = ?', [Setting::OPENING_HOURS]);
        $this->cleanup();
        $this->db->insert('auth', ['username' => self::SUPER, 'password' => 'unused', 'role' => 'ROLE_SUPERADMIN']);
        $this->db->insert('auth', ['username' => self::ADMIN, 'password' => 'unused', 'role' => 'ROLE_ADMIN']);
    }

    protected function tearDown(): void
    {
        $this->cleanup();
        $this->db->delete('settings', ['setting' => Setting::OPENING_HOURS]);
        if (false !== $this->saved) {
            $this->db->insert('settings', ['setting' => Setting::OPENING_HOURS, 'value' => $this->saved]);
        }
        $this->db->executeStatement('DELETE FROM radgroupcheck WHERE Attribute = ?', [OpeningHours::ATTR]);
        parent::tearDown();
    }

    private function cleanup(): void
    {
        $this->db->executeStatement('DELETE FROM auth WHERE username IN (?, ?)', [self::SUPER, self::ADMIN]);
        $id = $this->db->fetchOne('SELECT id FROM `groups` WHERE name = ?', [self::NEW_GROUP]);
        if (false !== $id) {
            $this->db->delete('radgroupcheck', ['GroupName' => (string) $id]);
            $this->db->delete('radgroupreply', ['GroupName' => (string) $id]);
            $this->db->delete('groups', ['id' => $id]);
        }
        $this->db->delete('settings', ['setting' => Setting::OPENING_HOURS]);
    }

    private function login(string $user = self::SUPER): void
    {
        $this->client->loginUser(static::getContainer()->get('doctrine')->getRepository(AdminUser::class)->find($user));
    }

    /**
     * @param array<string, array{0: bool, 1?: string, 2?: string}> $days day => [open, from, to]
     */
    private function save(bool $enabled, array $days = []): void
    {
        $this->login();
        $crawler = $this->client->request('GET', '/settings/opening-hours');
        self::assertResponseIsSuccessful();
        $form = $crawler->filter('#opening-hours-form')->form();
        $enabled ? $form['enabled']->tick() : $form['enabled']->untick();
        foreach (array_keys(OpeningHours::DAYS) as $day) {
            [$open, $from, $to] = ($days[$day] ?? [false]) + [1 => '08:00', 2 => '22:00'];
            $open ? $form["days[$day][open]"]->tick() : $form["days[$day][open]"]->untick();
            $form["days[$day][from]"] = $from;
            $form["days[$day][to]"] = $to;
        }
        $this->client->submit($form);
    }

    /** @return array<string, string> group id => Login-Time */
    private function rules(): array
    {
        return $this->db->fetchAllKeyValue('SELECT GroupName, Value FROM radgroupcheck WHERE Attribute = ?', [OpeningHours::ATTR]);
    }

    public function testSaveWritesLoginTimeToEveryGroup(): void
    {
        $all = array_map('strval', $this->db->fetchFirstColumn('SELECT id FROM `groups`'));
        $week = array_fill_keys(array_keys(OpeningHours::DAYS), [true, '08:00', '22:00']);
        $week['su'] = [false];
        $week['fr'] = [true, '08:00', '01:00'];
        $this->save(true, $week);
        self::assertResponseRedirects('/settings/opening-hours');

        $rule = 'Mo0800-2200,Tu0800-2200,We0800-2200,Th0800-2200,Fr0800-2400,Sa0000-0100,Sa0800-2200';
        $rules = $this->rules();
        self::assertSame($all, array_map('strval', array_keys($rules)));
        self::assertSame([$rule], array_values(array_unique($rules)));

        $this->client->followRedirect();
        self::assertSelectorTextContains('#login-time-rule', $rule);

        // A new group gets the rule too
        $crawler = $this->client->request('GET', '/group/new');
        $form = $crawler->filter('form[name="group"]')->form();
        $form['group[name]'] = self::NEW_GROUP;
        $this->client->submit($form);
        self::assertResponseRedirects('/groups/');
        $id = (string) $this->db->fetchOne('SELECT id FROM `groups` WHERE name = ?', [self::NEW_GROUP]);
        self::assertSame($rule, $this->rules()[$id] ?? null);

        // Switching off removes it everywhere
        $this->save(false, $week);
        self::assertSame([], $this->rules());
    }

    public function testValidation(): void
    {
        $this->save(true);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.alert-danger', 'at least one open day');
        self::assertSame([], $this->rules());

        $this->save(true, ['mo' => [true, '', '22:00']]);
        self::assertSelectorTextContains('.alert-danger', 'Monday');
    }

    public function testPortalShowsTodaysHours(): void
    {
        $today = strtolower(substr(OpeningHours::serverNow()->format('D'), 0, 2));
        $this->save(true, [$today => [true, '07:00', '21:30']]);
        $this->client->request('GET', self::PORTAL_URL);
        self::assertSelectorTextContains('#opening-hours-today', 'Open today 07:00–21:30');
        self::assertStringContainsString('Opening hours today: 07:00', (string) $this->client->getResponse()->getContent());

        $other = array_values(array_diff(array_keys(OpeningHours::DAYS), [$today]))[0];
        $this->save(true, [$other => [true]]);
        $this->client->request('GET', self::PORTAL_URL);
        self::assertSelectorTextContains('#opening-hours-today', 'closed today');

        $this->save(false);
        $this->client->request('GET', self::PORTAL_URL);
        self::assertSelectorNotExists('#opening-hours-today');
    }

    public function testOnlySuperAdmins(): void
    {
        $this->login(self::ADMIN);
        $this->client->request('GET', '/settings/opening-hours');
        self::assertResponseStatusCodeSame(403);
    }
}
