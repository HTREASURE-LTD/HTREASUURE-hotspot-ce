<?php

namespace App\Tests\Functional;

use App\Entity\Radius\Group;
use App\Entity\Radmin\User as AdminUser;
use App\Payment\PaymentService;
use App\Util\Agents;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Agents: the prepaid balance, top-ups and corrections, selling plans with a
 * commission, the agent's statement and the admin's sales report
 */
class AgentTest extends WebTestCase
{
    private const AGENT = 'phpunit-agent';
    private const AGENT2 = 'phpunit-agent2';
    private const CASHIER = 'phpunit-agentcashier';
    private const ADMIN = 'phpunit-agentadmin';
    private const USERS = [self::AGENT, self::AGENT2, self::CASHIER, self::ADMIN];

    private KernelBrowser $client;
    private Connection $db;
    private int $planId;
    private int $offPlanId;
    private string $groupName;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->db = static::getContainer()->get('doctrine.dbal.default_connection');
        try {
            $this->db->executeQuery('SELECT 1 FROM agent_ledger LIMIT 1');
        } catch (\Throwable $e) {
            self::markTestSkipped('Test database not available: ' . $e->getMessage());
        }
        $this->cleanup();
        foreach ([self::AGENT => Agents::ROLE, self::AGENT2 => Agents::ROLE, self::CASHIER => 'ROLE_CASHIER', self::ADMIN => 'ROLE_ADMIN'] as $user => $role) {
            $this->db->insert('auth', ['username' => $user, 'password' => 'unused', 'role' => $role]);
        }
        $group = static::getContainer()->get('doctrine')->getRepository(Group::class)->findOneBy([], ['id' => 'ASC']);
        $this->groupName = $group->getName();
        $payments = static::getContainer()->get(PaymentService::class);
        $this->planId = $payments->savePlan(null, 'PHPUnit agent day', 'All day', 50000, $group, true, 0);
        $this->offPlanId = $payments->savePlan(null, 'PHPUnit agent off', null, 10000, $group, false, 1);
    }

    protected function tearDown(): void
    {
        $this->cleanup();
        parent::tearDown();
    }

    private function cleanup(): void
    {
        $in = implode(',', array_fill(0, count(self::USERS), '?'));
        $batches = $this->db->fetchFirstColumn("SELECT id FROM voucher_batch WHERE created_by IN ($in)", self::USERS);
        foreach ($batches as $id) {
            foreach ($this->db->fetchFirstColumn('SELECT UserName FROM batch WHERE batchID = ?', [$id]) as $u) {
                foreach (['radcheck', 'radreply', 'radusergroup'] as $table) {
                    $this->db->delete($table, ['UserName' => $u]);
                }
                $this->db->delete('users', ['username' => $u]);
            }
            $this->db->delete('batch', ['batchID' => $id]);
            $this->db->delete('voucher_batch', ['id' => $id]);
        }
        $this->db->executeStatement("DELETE FROM agent_ledger WHERE username IN ($in)", self::USERS);
        $this->db->executeStatement("DELETE FROM agent WHERE username IN ($in)", self::USERS);
        $this->db->executeStatement("DELETE FROM auth WHERE username IN ($in)", self::USERS);
        $this->db->executeStatement("DELETE FROM payment_plan WHERE name LIKE 'PHPUnit agent%'");
    }

    private function login(string $user): void
    {
        $this->client->loginUser(static::getContainer()->get('doctrine')->getRepository(AdminUser::class)->find($user));
    }

    private function agents(): Agents
    {
        return static::getContainer()->get(Agents::class);
    }

    /** A token from the agent's page, as the admin's browser gets it */
    private function adminToken(string $agent): string
    {
        $crawler = $this->client->request('GET', '/agents/' . $agent);
        self::assertResponseIsSuccessful();

        return (string) $crawler->filter('#balance-form input[name=_token]')->attr('value');
    }

    public function testAdminSetsCommissionAndTopsUp(): void
    {
        $this->login(self::ADMIN);
        $crawler = $this->client->request('GET', '/agents');
        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('tr[data-agent="' . self::AGENT . '"]'));
        self::assertCount(0, $crawler->filter('tr[data-agent="' . self::CASHIER . '"]'));

        $token = $this->adminToken(self::AGENT);
        $this->client->request('POST', '/agents/' . self::AGENT . '/settings', ['_token' => $token, 'commission' => '12.5', 'phone' => '+234 803 000 0000', 'note' => 'Shop by the gate']);
        self::assertResponseRedirects('/agents/' . self::AGENT);
        self::assertSame(1250, $this->agents()->get(self::AGENT)['commission_bp']);
        // Over 50%: refused, unchanged
        $this->client->request('POST', '/agents/' . self::AGENT . '/settings', ['_token' => $token, 'commission' => '60']);
        self::assertSame(1250, $this->agents()->get(self::AGENT)['commission_bp']);

        $this->client->request('POST', '/agents/' . self::AGENT . '/balance', ['_token' => $token, 'direction' => 'topup', 'amount' => '1,000', 'note' => 'Transfer 123']);
        self::assertResponseRedirects();
        self::assertSame(100000, $this->agents()->balance(self::AGENT));
        $this->client->followRedirect();
        self::assertAnySelectorTextContains('.alert-success', 'Added ₦1,000.');
        // A correction needs a reason, and cannot go below zero
        $this->client->request('POST', '/agents/' . self::AGENT . '/balance', ['_token' => $token, 'direction' => 'deduct', 'amount' => '200', 'note' => '']);
        self::assertSame(100000, $this->agents()->balance(self::AGENT));
        $this->client->request('POST', '/agents/' . self::AGENT . '/balance', ['_token' => $token, 'direction' => 'deduct', 'amount' => '5000', 'note' => 'Typo']);
        self::assertSame(100000, $this->agents()->balance(self::AGENT));
        $this->client->request('POST', '/agents/' . self::AGENT . '/balance', ['_token' => $token, 'direction' => 'deduct', 'amount' => '200', 'note' => 'Entered twice']);
        self::assertSame(80000, $this->agents()->balance(self::AGENT));
        // Nonsense amounts
        foreach (['0', '-5', 'abc', '20000000'] as $amount) {
            $this->client->request('POST', '/agents/' . self::AGENT . '/balance', ['_token' => $token, 'direction' => 'topup', 'amount' => $amount]);
        }
        self::assertSame(80000, $this->agents()->balance(self::AGENT));

        $crawler = $this->client->request('GET', '/agents/' . self::AGENT);
        self::assertSelectorTextContains('#tile-balance', '₦800');
        self::assertSelectorTextContains('#tile-commission', '12.5%');
        self::assertCount(1, $crawler->filter('#statement tr[data-kind="topup"]'));
        self::assertCount(1, $crawler->filter('#statement tr[data-kind="deduct"]'));
        self::assertSelectorTextContains('#closing', '₦800');

        // Wrong token; not an agent
        $this->client->request('POST', '/agents/' . self::AGENT . '/balance', ['_token' => 'nope', 'amount' => '10']);
        self::assertResponseStatusCodeSame(403);
        $this->client->request('GET', '/agents/' . self::CASHIER);
        self::assertResponseStatusCodeSame(404);
    }

    public function testStaffCannotOpenTheAgentPages(): void
    {
        foreach ([self::AGENT, self::CASHIER] as $user) {
            $this->login($user);
            $this->client->request('GET', '/agents');
            self::assertResponseStatusCodeSame(403);
            $this->client->request('GET', '/agents/' . self::AGENT);
            self::assertResponseStatusCodeSame(403);
        }
        // The statement is for agents only
        $this->login(self::CASHIER);
        $this->client->request('GET', '/vouchers/statement');
        self::assertResponseStatusCodeSame(403);
    }

    public function testAgentSellsFromTheBalance(): void
    {
        $this->agents()->save(self::AGENT, 1000, null, null); // 10%
        $this->agents()->topUp(self::AGENT, 100000, null, self::ADMIN); // ₦1,000

        $this->login(self::AGENT);
        $crawler = $this->client->request('GET', '/vouchers/new');
        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('#sell-form input[name=plan][value="' . $this->planId . '"][data-price="50000"]'));
        self::assertCount(0, $crawler->filter('#sell-form input[name=plan][value="' . $this->offPlanId . '"]'));
        self::assertSelectorNotExists('input[name$="[group]"]'); // not the cashier's form: no free choice of group or price
        $token = (string) $crawler->filter('#sell-form input[name=_token]')->attr('value');

        // 2 × ₦500 less 10% = ₦900 from the balance
        $this->client->request('POST', '/vouchers/new', ['_token' => $token, 'plan' => $this->planId, 'quantity' => '2']);
        self::assertResponseRedirects();
        $batchId = (int) basename((string) $this->client->getResponse()->headers->get('Location'));
        self::assertSame(10000, $this->agents()->balance(self::AGENT));
        $batch = $this->db->fetchAssociative('SELECT * FROM voucher_batch WHERE id = ?', [$batchId]);
        self::assertSame(self::AGENT, $batch['created_by']);
        self::assertSame(50000, (int) $batch['price_kobo']);
        self::assertSame($this->groupName, $batch['group_name']);
        self::assertSame(2, (int) $this->db->fetchOne('SELECT COUNT(*) FROM batch WHERE batchID = ?', [$batchId]));
        $sale = $this->db->fetchAssociative("SELECT * FROM agent_ledger WHERE username = ? AND kind = 'sale'", [self::AGENT]);
        self::assertSame(-90000, (int) $sale['amount_kobo']);
        self::assertSame(100000, (int) $sale['retail_kobo']);
        self::assertSame(10000, (int) $sale['commission_kobo']);
        self::assertSame($batchId, (int) $sale['batch_id']);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-success', '₦900');

        // ₦450 more: not enough (₦100 left), nothing made
        $this->client->request('POST', '/vouchers/new', ['_token' => $token, 'plan' => $this->planId, 'quantity' => '1']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('#sell-form .alert-danger', '₦350 short');
        // An inactive plan, a bad quantity
        $this->client->request('POST', '/vouchers/new', ['_token' => $token, 'plan' => $this->offPlanId, 'quantity' => '1']);
        self::assertResponseStatusCodeSame(422);
        $this->client->request('POST', '/vouchers/new', ['_token' => $token, 'plan' => $this->planId, 'quantity' => '0']);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(1, (int) $this->db->fetchOne('SELECT COUNT(*) FROM voucher_batch WHERE created_by = ?', [self::AGENT]));
        self::assertSame(10000, $this->agents()->balance(self::AGENT));

        // A commission change applies to the next sales only
        $this->agents()->save(self::AGENT, 2000, null, null);
        self::assertSame(10000, (int) $this->db->fetchOne("SELECT commission_kobo FROM agent_ledger WHERE username = ? AND kind = 'sale'", [self::AGENT]));
    }

    public function testStatementAndSalesReport(): void
    {
        $this->agents()->save(self::AGENT, 1000, null, null);
        $this->agents()->topUp(self::AGENT, 200000, 'Cash', self::ADMIN);
        $plan = static::getContainer()->get(PaymentService::class)->plan($this->planId);
        $result = $this->agents()->sell(self::AGENT, $plan, 3, 'PHPUnit sale', 6, 6);
        self::assertSame(135000, $result['cost_kobo']);
        self::assertSame(65000, $result['balance_kobo']);
        // Another agent's batch stays out of reach
        $this->agents()->topUp(self::AGENT2, 50000, null, self::ADMIN);
        $other = $this->agents()->sell(self::AGENT2, $plan, 1, 'PHPUnit other', 6, 6);

        $this->login(self::AGENT);
        $this->client->request('GET', '/vouchers');
        self::assertSelectorTextContains('#agent-balance', '₦650');
        $crawler = $this->client->request('GET', '/vouchers/statement');
        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('#statement tr[data-kind="sale"]'));
        self::assertCount(1, $crawler->filter('#statement tr[data-kind="topup"]'));
        self::assertSelectorTextContains('#tile-sold', '3 · ₦1,500');
        self::assertSelectorTextContains('#tile-earned', '₦150');
        self::assertSelectorTextContains('#closing', '₦650');
        // Before any entry: opening balance 0
        $crawler = $this->client->request('GET', '/vouchers/statement?from=' . date('Y-m-d') . '&to=' . date('Y-m-d'));
        self::assertSelectorTextContains('#opening', '₦0');
        $this->client->request('GET', '/vouchers/' . $other['batch_id']);
        self::assertResponseStatusCodeSame(404);

        $this->login(self::ADMIN);
        $crawler = $this->client->request('GET', '/agents');
        $row = $crawler->filter('tr[data-agent="' . self::AGENT . '"]');
        self::assertStringContainsString('₦1,500', $row->text());
        self::assertStringContainsString('₦150', $row->text());
        self::assertStringContainsString('₦1,350', $row->text());
        self::assertSame('65000', $row->filter('[data-balance]')->attr('data-balance'));

        $this->client->request('GET', '/agents.csv');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString(self::AGENT . ',10,3,1500,150,1350,2000,650', $this->client->getInternalResponse()->getContent());
    }

    public function testCashiersKeepTheirOwnForm(): void
    {
        $this->login(self::CASHIER);
        $this->client->request('GET', '/vouchers/new');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('input[name$="[quantity]"]');
        self::assertSelectorNotExists('#sell-form');
        $this->client->request('GET', '/vouchers');
        self::assertSelectorNotExists('#agent-balance');
    }
}
