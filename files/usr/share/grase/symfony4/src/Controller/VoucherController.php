<?php

namespace App\Controller;

use App\Data\VoucherBatchData;
use App\Entity\Radius\Group;
use App\Entity\Setting;
use App\Form\Voucher\VoucherBatchType;
use App\Payment\PaymentService;
use App\Util\Agents;
use App\Util\PortalBranding;
use App\Util\SettingsUtils;
use App\Util\VoucherQr;
use App\Util\VoucherService;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Voucher batches: create many accounts at once and print them as tickets
 */
#[Route('/vouchers', name: 'grase_vouchers')]
#[IsGranted('ROLE_CASHIER')]
class VoucherController extends AbstractController
{
    public function __construct(
        private readonly VoucherService $vouchers,
        private readonly TranslatorInterface $translator,
        private readonly ManagerRegistry $doctrine,
    ) {
    }

    #[Route('', name: '')]
    public function listAction(Agents $agents): Response
    {
        // Admins see every batch; cashiers only the ones they made
        $owner = $this->ownerFilter();

        return $this->render('vouchers/list.html.twig', [
            'batches'  => $this->vouchers->listBatches($owner),
            'sales'    => $this->vouchers->todaysSales($owner),
            'allStaff' => null === $owner,
            'agent'    => $this->isGranted(Agents::ROLE) ? $agents->get((string) $owner) : null,
        ]);
    }

    /**
     * End-of-day report: what each cashier sold on a day, to check against the cash
     * drawer. Cashiers see their own; admins anyone's.
     */
    #[Route('/end-of-day', name: '_eod', methods: ['GET'])]
    public function endOfDayAction(Request $request, PortalBranding $branding): Response
    {
        $today = new \DateTimeImmutable('today');
        $day = \DateTimeImmutable::createFromFormat('!Y-m-d', (string) $request->query->get('date', $today->format('Y-m-d')));
        if (false === $day || $day > $today || $day < $today->modify('-2 years')) {
            $day = $today;
        }
        $owner = $this->ownerFilter();
        $cashier = $owner;
        if (null === $owner) {
            $chosen = trim((string) $request->query->get('cashier', ''));
            $cashier = '' === $chosen ? null : $chosen;
        }
        $staff = $this->vouchers->endOfDay($day, $cashier);
        $print = $request->query->getBoolean('print');

        return $this->render($print ? 'vouchers/eod_print.html.twig' : 'vouchers/eod.html.twig', [
            'day'       => $day,
            'today'     => $today,
            'staff'     => $staff,
            'cashier'   => $cashier,
            'allStaff'  => null === $owner,
            'names'     => null === $owner ? $this->vouchers->staffNames() : [],
            'portal'    => $branding->forPortal(),
            'printedBy' => $this->getUser()?->getUserIdentifier(),
            'printedAt' => new \DateTimeImmutable(),
        ]);
    }

    #[Route('/new', name: '_new')]
    public function newAction(Request $request, SettingsUtils $settings, Agents $agents, PaymentService $payments): Response
    {
        if ($this->isGranted(Agents::ROLE)) {
            return $this->agentNew($request, $settings, $agents, $payments);
        }
        $data = new VoucherBatchData();
        $data->name = $this->translator->trans('vouchers.form.name.default', ['date' => date('j M Y')]);
        $data->usernameLength = max(4, (int) ($settings->getSettingValue(Setting::USERNAME_LENGTH) ?: 6));
        $data->passwordLength = max(4, (int) ($settings->getSettingValue(Setting::PASSWORD_LENGTH) ?: 6));
        $form = $this->createForm(VoucherBatchType::class, $data);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $batchId = $this->vouchers->createBatch(
                trim((string) $data->name),
                $data->group,
                (int) $data->quantity,
                (string) $data->prefix,
                $data->usernameLength,
                $data->passwordLength,
                $this->getUser()?->getUserIdentifier(),
                null === $data->price ? null : (int) round($data->price * 100),
            );
            $this->addFlash('success', $this->translator->trans('vouchers.created', ['count' => $data->quantity]));

            return $this->redirectToRoute('grase_vouchers_show', ['id' => $batchId]);
        }

        // Passing the form (not its view) gives 422 on invalid input
        return $this->render('vouchers/new.html.twig', ['form' => $form]);
    }

    /**
     * Agents sell the plans of Payments > Plans at their price; the balance
     * pays the price less the agent's commission
     */
    private function agentNew(Request $request, SettingsUtils $settings, Agents $agents, PaymentService $payments): Response
    {
        $username = (string) $this->getUser()?->getUserIdentifier();
        $plans = $payments->plans(true);
        $values = ['plan' => (string) ($plans[0]['id'] ?? ''), 'quantity' => '1'];
        $errors = [];
        $status = Response::HTTP_OK;
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('agent-sell', (string) $request->request->get('_token'))) {
                throw $this->createAccessDeniedException('Invalid CSRF token');
            }
            $values = ['plan' => (string) $request->request->get('plan'), 'quantity' => trim((string) $request->request->get('quantity'))];
            $plan = null;
            foreach ($plans as $p) {
                if ((string) $p['id'] === $values['plan']) {
                    $plan = $p;
                }
            }
            $quantity = ctype_digit($values['quantity']) ? (int) $values['quantity'] : 0;
            if (null === $plan) {
                $errors[] = $this->translator->trans('agents.sell.error.plan');
            }
            if ($quantity < 1 || $quantity > VoucherService::MAX_PER_BATCH) {
                $errors[] = $this->translator->trans('agents.sell.error.quantity', ['max' => VoucherService::MAX_PER_BATCH]);
            }
            if ([] === $errors) {
                $result = $agents->sell(
                    $username,
                    $plan,
                    $quantity,
                    sprintf('%s · %s', $plan['name'], date('j M Y, H:i')),
                    max(4, (int) ($settings->getSettingValue(Setting::USERNAME_LENGTH) ?: 6)),
                    max(4, (int) ($settings->getSettingValue(Setting::PASSWORD_LENGTH) ?: 6)),
                );
                if (isset($result['batch_id'])) {
                    $this->addFlash('success', $this->translator->trans('agents.sell.done', [
                        'count'   => $quantity,
                        'cost'    => self::naira($result['cost_kobo']),
                        'balance' => self::naira($result['balance_kobo']),
                    ]));

                    return $this->redirectToRoute('grase_vouchers_show', ['id' => $result['batch_id']]);
                }
                $errors[] = $this->translator->trans('agents.sell.error.balance', [
                    'cost'    => self::naira($result['cost_kobo']),
                    'balance' => self::naira($result['balance_kobo']),
                    'short'   => self::naira($result['short_kobo']),
                ]);
            }
            $status = Response::HTTP_UNPROCESSABLE_ENTITY;
        }

        return $this->render('vouchers/new_agent.html.twig', [
            'agent'  => $agents->get($username),
            'plans'  => $plans,
            'values' => $values,
            'errors' => $errors,
            'max'    => VoucherService::MAX_PER_BATCH,
        ], new Response(null, $status));
    }

    private static function naira(int $kobo): string
    {
        return '₦' . number_format($kobo / 100, $kobo % 100 ? 2 : 0);
    }

    #[Route('/{id}', name: '_show', requirements: ['id' => '\d+'])]
    public function showAction(int $id): Response
    {
        $batch = $this->batchOr404($id);

        return $this->render('vouchers/show.html.twig', [
            'batch'    => $batch,
            'vouchers' => $this->vouchers->getVouchers($id),
        ]);
    }

    /**
     * Printable tickets with a QR code that fills in the portal login: an A4
     * sheet of 21 (default) or receipt-printer tickets (?size=receipt, 58 mm
     * wide, one per voucher). ?unused=1 leaves out used vouchers; ?only=<username>
     * prints one voucher of the batch.
     */
    #[Route('/{id}/print', name: '_print', requirements: ['id' => '\d+'])]
    public function printAction(int $id, Request $request, PortalBranding $branding, SettingsUtils $settings, VoucherQr $qr): Response
    {
        $batch = $this->batchOr404($id);
        $vouchers = $this->vouchers->getVouchers($id);
        if ($request->query->getBoolean('unused')) {
            $vouchers = array_values(array_filter($vouchers, static fn (array $v) => !$v['used']));
        }
        $only = (string) $request->query->get('only');
        if ('' !== $only) {
            $vouchers = array_values(array_filter($vouchers, static fn (array $v) => $v['username'] === $only));
            if ([] === $vouchers) {
                throw $this->createNotFoundException();
            }
        }

        return $this->renderTickets($vouchers, $batch['name'], $batch['price_kobo'], 'receipt' === $request->query->get('size'), $branding, $settings, $qr);
    }

    /**
     * The QR code of one voucher, large on screen: the customer scans it from the
     * cashier's screen instead of a printed ticket
     */
    #[Route('/{id}/qr/{username}.svg', name: '_qr', requirements: ['id' => '\d+', 'username' => '[^/]{1,64}'], methods: ['GET'])]
    public function qrAction(int $id, string $username, VoucherQr $qr): Response
    {
        $this->batchOr404($id);
        foreach ($this->vouchers->getVouchers($id) as $voucher) {
            if ($voucher['username'] === $username && null !== $voucher['password']) {
                return $this->svgResponse($qr->svg($username, (string) $voucher['password']));
            }
        }
        throw $this->createNotFoundException();
    }

    /** A receipt ticket for any account with a password (admins, from the user's page) */
    #[Route('/ticket/{username}', name: '_ticket', requirements: ['username' => '[^/]{1,64}'], methods: ['GET'])]
    #[IsGranted('ROLE_ADMIN')]
    public function ticketAction(string $username, Request $request, PortalBranding $branding, SettingsUtils $settings, VoucherQr $qr): Response
    {
        $voucher = $this->vouchers->getVoucher($username) ?? throw $this->createNotFoundException();

        return $this->renderTickets([$voucher], $username, null, 'a4' !== $request->query->get('size'), $branding, $settings, $qr);
    }

    /** The QR code of any account with a password (admins, on the user's page) */
    #[Route('/ticket/{username}/qr.svg', name: '_ticket_qr', requirements: ['username' => '[^/]{1,64}'], methods: ['GET'])]
    #[IsGranted('ROLE_ADMIN')]
    public function ticketQrAction(string $username, VoucherQr $qr): Response
    {
        $voucher = $this->vouchers->getVoucher($username) ?? throw $this->createNotFoundException();

        return $this->svgResponse($qr->svg($username, (string) $voucher['password']));
    }

    private function svgResponse(string $svg): Response
    {
        return new Response($svg, Response::HTTP_OK, [
            'Content-Type'  => 'image/svg+xml',
            // It logs a customer in: keep it out of caches
            'Cache-Control' => 'no-store, private',
        ]);
    }

    private function renderTickets(array $vouchers, string $title, ?int $priceKobo, bool $receipt, PortalBranding $branding, SettingsUtils $settings, VoucherQr $qr): Response
    {
        $groups = [];
        foreach ($this->doctrine->getRepository(Group::class)->findAll() as $group) {
            $groups[$group->getName()] = $group;
        }
        foreach ($vouchers as &$voucher) {
            $voucher['qr'] = $qr->svg($voucher['username'], (string) $voucher['password']);
            $voucher['group'] = $groups[$voucher['group_name']] ?? null;
        }
        unset($voucher);

        $response = $this->render($receipt ? 'vouchers/print_receipt.html.twig' : 'vouchers/print.html.twig', [
            'title'     => $title,
            'vouchers'  => $vouchers,
            'priceKobo' => $priceKobo,
            'portal'    => $branding->forPortal(),
            'wifiName'  => $settings->getSettingValue(Setting::PORTAL_WIFI_NAME),
        ]);
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }

    #[Route('/{id}.csv', name: '_csv', requirements: ['id' => '\d+'])]
    public function csvAction(int $id): StreamedResponse
    {
        $batch = $this->batchOr404($id);
        $vouchers = $this->vouchers->getVouchers($id);
        $response = new StreamedResponse(static function () use ($vouchers): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['username', 'password', 'group', 'data_limit_bytes', 'time_limit_seconds', 'used'], escape: '');
            foreach ($vouchers as $v) {
                fputcsv($out, [$v['username'], $v['password'], $v['group_name'], $v['max_octets'], $v['max_seconds'], $v['used'] ? 'yes' : 'no'], escape: '');
            }
            fclose($out);
        });
        $filename = preg_replace('/[^A-Za-z0-9_-]+/', '-', $batch['name']) ?: 'vouchers';
        $response->headers->set('Content-Type', 'text/csv; charset=utf-8');
        $response->headers->set('Content-Disposition', sprintf('attachment; filename="%s.csv"', trim($filename, '-')));

        return $response;
    }

    /** null for admins (all batches), otherwise the cashier's username */
    private function ownerFilter(): ?string
    {
        return $this->isGranted('ROLE_ADMIN') ? null : (string) $this->getUser()?->getUserIdentifier();
    }

    private function batchOr404(int $id): array
    {
        $batch = $this->vouchers->getBatch($id) ?? throw $this->createNotFoundException();
        // A cashier cannot open (or print) another staff member's vouchers
        $owner = $this->ownerFilter();
        if (null !== $owner && $batch['created_by'] !== $owner) {
            throw $this->createNotFoundException();
        }

        return $batch;
    }
}
