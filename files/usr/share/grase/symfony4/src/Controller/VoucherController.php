<?php

namespace App\Controller;

use App\Data\VoucherBatchData;
use App\Entity\Radius\Group;
use App\Entity\Setting;
use App\Form\Voucher\VoucherBatchType;
use App\Util\PortalBranding;
use App\Util\SettingsUtils;
use App\Util\VoucherService;
use chillerlan\QRCode\Output\QRMarkupSVG;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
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
    public function listAction(): Response
    {
        // Admins see every batch; cashiers only the ones they made
        $owner = $this->ownerFilter();

        return $this->render('vouchers/list.html.twig', [
            'batches'  => $this->vouchers->listBatches($owner),
            'sales'    => $this->vouchers->todaysSales($owner),
            'allStaff' => null === $owner,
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
    public function newAction(Request $request, SettingsUtils $settings): Response
    {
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
     * Printable A4 tickets with a QR code that fills in the portal login
     */
    #[Route('/{id}/print', name: '_print', requirements: ['id' => '\d+'])]
    public function printAction(int $id, Request $request, PortalBranding $branding, SettingsUtils $settings): Response
    {
        $batch = $this->batchOr404($id);
        $vouchers = $this->vouchers->getVouchers($id);
        if ($request->query->getBoolean('unused')) {
            $vouchers = array_values(array_filter($vouchers, static fn (array $v) => !$v['used']));
        }

        $lanIp = (string) $settings->getSettingValue(Setting::NETWORK_LAN_IP);
        $lanIp = filter_var($lanIp, FILTER_VALIDATE_IP) ? $lanIp : '10.1.0.1';
        $qrOptions = new QROptions([
            'outputInterface' => QRMarkupSVG::class,
            'outputBase64'    => false,
            'eccLevel'        => \chillerlan\QRCode\Common\EccLevel::M,
            'addQuietzone'    => true,
            'quietzoneSize'   => 1,
            'svgAddXmlHeader' => false,
            'drawLightModules' => false,
        ]);
        $groups = [];
        foreach ($this->doctrine->getRepository(Group::class)->findAll() as $group) {
            $groups[$group->getName()] = $group;
        }

        foreach ($vouchers as &$voucher) {
            // Credentials go in the fragment: never sent to any server, read by the portal page
            $url = sprintf('http://%s/grase/uam#u=%s&p=%s', $lanIp, rawurlencode($voucher['username']), rawurlencode((string) $voucher['password']));
            $voucher['qr'] = (new QRCode($qrOptions))->render($url);
            $voucher['group'] = $groups[$voucher['group_name']] ?? null;
        }
        unset($voucher);

        return $this->render('vouchers/print.html.twig', [
            'batch'    => $batch,
            'vouchers' => $vouchers,
            'portal'   => $branding->forPortal(),
            'wifiName' => $settings->getSettingValue(Setting::PORTAL_WIFI_NAME),
        ]);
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
