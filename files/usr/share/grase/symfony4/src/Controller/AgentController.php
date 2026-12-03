<?php

namespace App\Controller;

use App\Util\Agents;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Agents (shops, kiosks) that sell vouchers from a prepaid balance: the sales
 * report, each agent's commission and balance, and the agent's own statement
 */
class AgentController extends AbstractController
{
    private const USERNAME = '[A-Za-z0-9._@-]{1,50}';

    public function __construct(
        private readonly Agents $agents,
        private readonly TranslatorInterface $translator,
        private readonly LoggerInterface $auditLogger,
    ) {
    }

    #[Route('/agents', name: 'grase_agents', methods: ['GET'])]
    #[IsGranted('ROLE_ADMIN')]
    public function listAction(Request $request): Response
    {
        [$from, $to] = self::period($request);
        $rows = $this->agents->report($from, $to);

        return $this->render('agents/list.html.twig', [
            'rows'   => $rows,
            'from'   => $from,
            'to'     => $to,
            'today'  => new \DateTimeImmutable('today'),
            'totals' => [
                'balance_kobo'    => array_sum(array_column($rows, 'balance_kobo')),
                'vouchers'        => array_sum(array_column($rows, 'vouchers')),
                'retail_kobo'     => array_sum(array_column($rows, 'retail_kobo')),
                'commission_kobo' => array_sum(array_column($rows, 'commission_kobo')),
                'cost_kobo'       => array_sum(array_column($rows, 'cost_kobo')),
                'topups_kobo'     => array_sum(array_column($rows, 'topups_kobo')),
            ],
        ]);
    }

    #[Route('/agents.csv', name: 'grase_agents_csv', methods: ['GET'])]
    #[IsGranted('ROLE_ADMIN')]
    public function csvAction(Request $request): StreamedResponse
    {
        [$from, $to] = self::period($request);
        $rows = $this->agents->report($from, $to);
        $response = new StreamedResponse(static function () use ($rows): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['agent', 'commission_percent', 'vouchers', 'sales_naira', 'commission_naira', 'paid_from_balance_naira', 'topups_naira', 'balance_naira'], escape: '');
            foreach ($rows as $r) {
                fputcsv($out, [
                    $r['username'], $r['commission_bp'] / 100, $r['vouchers'],
                    self::naira($r['retail_kobo']), self::naira($r['commission_kobo']), self::naira($r['cost_kobo']),
                    self::naira($r['topups_kobo']), self::naira($r['balance_kobo']),
                ], escape: '');
            }
            fclose($out);
        });
        $response->headers->set('Content-Type', 'text/csv; charset=utf-8');
        $response->headers->set('Content-Disposition', sprintf('attachment; filename="agents-%s-to-%s.csv"', $from->format('Y-m-d'), $to->format('Y-m-d')));

        return $response;
    }

    #[Route('/agents/{username}', name: 'grase_agent', requirements: ['username' => self::USERNAME], methods: ['GET'])]
    #[IsGranted('ROLE_ADMIN')]
    public function showAction(string $username, Request $request): Response
    {
        $this->agentOr404($username);
        [$from, $to] = self::period($request);

        return $this->render('agents/show.html.twig', $this->statementData($username, $from, $to) + [
            'today' => new \DateTimeImmutable('today'),
        ]);
    }

    /** Commission, phone and note */
    #[Route('/agents/{username}/settings', name: 'grase_agent_settings', requirements: ['username' => self::USERNAME], methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function settingsAction(string $username, Request $request): Response
    {
        $this->agentOr404($username);
        $this->checkCsrf($request, 'agent-' . $username);
        $percent = str_replace(',', '.', trim((string) $request->request->get('commission')));
        $phone = trim((string) $request->request->get('phone'));
        $note = trim((string) $request->request->get('note'));
        $bp = preg_match('/^\d{1,2}(\.\d{1,2})?$/', $percent) ? (int) round((float) $percent * 100) : -1;
        if ($bp < 0 || $bp > Agents::MAX_COMMISSION_BP) {
            $this->addFlash('danger', $this->translator->trans('agents.error.commission'));
        } elseif ('' !== $phone && !preg_match('/^\+?[0-9 ]{7,20}$/', $phone)) {
            $this->addFlash('danger', $this->translator->trans('agents.error.phone'));
        } elseif (mb_strlen($note) > 255) {
            $this->addFlash('danger', $this->translator->trans('agents.error.note'));
        } else {
            $before = $this->agents->get($username)['commission_bp'];
            $this->agents->save($username, $bp, '' === $phone ? null : $phone, '' === $note ? null : $note);
            $this->auditLogger->info('agents.saved_audit', ['username' => $username, 'commission_bp' => [$before, $bp]]);
            $this->addFlash('success', $this->translator->trans('agents.saved', ['username' => $username]));
        }

        return $this->redirectToRoute('grase_agent', ['username' => $username]);
    }

    /** Money the agent paid in, or a correction taken off */
    #[Route('/agents/{username}/balance', name: 'grase_agent_balance', requirements: ['username' => self::USERNAME], methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function balanceAction(string $username, Request $request): Response
    {
        $this->agentOr404($username);
        $this->checkCsrf($request, 'agent-' . $username);
        $naira = str_replace(',', '', trim((string) $request->request->get('amount')));
        $kobo = preg_match('/^\d{1,7}(\.\d{1,2})?$/', $naira) ? (int) round((float) $naira * 100) : 0;
        $deduct = 'deduct' === $request->request->get('direction');
        $note = trim((string) $request->request->get('note'));
        $by = $this->getUser()?->getUserIdentifier();

        if ($kobo < 1 || $kobo > Agents::MAX_TOPUP_KOBO) {
            $this->addFlash('danger', $this->translator->trans('agents.error.amount'));
        } elseif (mb_strlen($note) > 255) {
            $this->addFlash('danger', $this->translator->trans('agents.error.note'));
        } elseif ($deduct && '' === $note) {
            $this->addFlash('danger', $this->translator->trans('agents.error.deduct_note'));
        } elseif ($deduct) {
            $balance = $this->agents->deduct($username, $kobo, $note, $by);
            if (null === $balance) {
                $this->addFlash('danger', $this->translator->trans('agents.error.deduct_balance'));
            } else {
                $this->auditLogger->info('agents.deducted_audit', ['username' => $username, 'amount_kobo' => $kobo, 'note' => $note]);
                $this->addFlash('success', $this->translator->trans('agents.deducted', ['amount' => self::money($kobo), 'balance' => self::money($balance)]));
            }
        } else {
            $balance = $this->agents->topUp($username, $kobo, '' === $note ? null : $note, $by);
            $this->auditLogger->info('agents.topup_audit', ['username' => $username, 'amount_kobo' => $kobo, 'note' => $note]);
            $this->addFlash('success', $this->translator->trans('agents.topped_up', ['amount' => self::money($kobo), 'balance' => self::money($balance)]));
        }

        return $this->redirectToRoute('grase_agent', ['username' => $username]);
    }

    /** The agent's own balance and statement */
    #[Route('/vouchers/statement', name: 'grase_agent_statement', methods: ['GET'])]
    #[IsGranted(Agents::ROLE)]
    public function statementAction(Request $request): Response
    {
        [$from, $to] = self::period($request);
        $username = (string) $this->getUser()?->getUserIdentifier();

        return $this->render('agents/statement.html.twig', $this->statementData($username, $from, $to) + [
            'today' => new \DateTimeImmutable('today'),
        ]);
    }

    private function statementData(string $username, \DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        $entries = $this->agents->statement($username, $from, $to);
        $sales = array_filter($entries, static fn (array $e) => Agents::SALE === $e['kind']);

        return [
            'agent'   => $this->agents->get($username),
            'entries' => $entries,
            'from'    => $from,
            'to'      => $to,
            'opening' => $this->agents->balanceBefore($username, $from),
            'closing' => $this->agents->balanceBefore($username, $to->modify('+1 day')),
            'sold'    => [
                'vouchers'        => array_sum(array_column($sales, 'vouchers')),
                'retail_kobo'     => array_sum(array_column($sales, 'retail_kobo')),
                'commission_kobo' => array_sum(array_column($sales, 'commission_kobo')),
            ],
        ];
    }

    private function agentOr404(string $username): void
    {
        if (!$this->agents->isAgent($username)) {
            throw $this->createNotFoundException();
        }
    }

    private function checkCsrf(Request $request, string $id): void
    {
        if (!$this->isCsrfTokenValid($id, (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token');
        }
    }

    /**
     * ?from=&to= (Y-m-d), by default this month so far; at most two years back
     *
     * @return array{0: \DateTimeImmutable, 1: \DateTimeImmutable}
     */
    private static function period(Request $request): array
    {
        $today = new \DateTimeImmutable('today');
        $parse = static function (mixed $value) use ($today): ?\DateTimeImmutable {
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', (string) $value);

            return false === $date || $date > $today || $date < $today->modify('-2 years') ? null : $date;
        };
        $from = $parse($request->query->get('from')) ?? $today->modify('first day of this month');
        $to = $parse($request->query->get('to')) ?? $today;

        return $from > $to ? [$to, $from] : [$from, $to];
    }

    /** ₦1,500 or ₦1,500.50, for messages */
    private static function money(int $kobo): string
    {
        return '₦' . number_format($kobo / 100, $kobo % 100 ? 2 : 0);
    }

    /** 1500 or 1500.50, for the CSV */
    private static function naira(int $kobo): string
    {
        return number_format($kobo / 100, $kobo % 100 ? 2 : 0, '.', '');
    }
}
