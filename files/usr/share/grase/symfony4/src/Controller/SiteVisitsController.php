<?php

namespace App\Controller;

use App\Entity\Setting;
use App\Network\SiteVisits;
use App\Util\SettingsUtils;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Sessions > Site visits: which sites logged-in customers opened
 */
#[IsGranted('ROLE_ADMIN')]
class SiteVisitsController extends AbstractController
{
    public function __construct(
        private readonly SiteVisits $visits,
        private readonly TranslatorInterface $translator,
    ) {
    }

    /**
     * @return array{user: string, q: string, from: string, to: string}
     */
    private function filter(Request $request): array
    {
        $date = static function (mixed $value, string $default): string {
            $d = \DateTimeImmutable::createFromFormat('!Y-m-d', (string) $value);

            return false !== $d && $d->format('Y-m-d') === (string) $value ? (string) $value : $default;
        };
        $today = (new \DateTimeImmutable())->format('Y-m-d');
        $from = $date($request->query->get('from'), $today);
        $to = $date($request->query->get('to'), $today);
        if ($to < $from) {
            [$from, $to] = [$to, $from];
        }

        return [
            'user' => mb_substr(trim((string) $request->query->get('user', '')), 0, 64),
            'q'    => mb_substr(trim((string) $request->query->get('q', '')), 0, 100),
            'from' => $from,
            'to'   => $to,
        ];
    }

    #[Route('/site-visits', name: 'grase_site_visits', methods: ['GET'])]
    public function indexAction(Request $request): Response
    {
        $filter = $this->filter($request);
        $page = max(1, $request->query->getInt('page', 1));
        $total = $this->visits->count($filter);

        return $this->render('site_visits/index.html.twig', [
            'filter'   => $filter,
            'visits'   => $this->visits->search($filter, $page),
            'total'    => $total,
            'page'     => $page,
            'pages'    => max(1, (int) ceil($total / SiteVisits::PAGE_SIZE)),
            'topSites' => $this->visits->topSites($filter),
            'enabled'  => $this->visits->isEnabled(),
            'days'     => $this->visits->retentionDays(),
            'maxDays'  => SiteVisits::MAX_DAYS,
        ]);
    }

    #[Route('/site-visits.csv', name: 'grase_site_visits_csv', methods: ['GET'])]
    public function csvAction(Request $request): StreamedResponse
    {
        $filter = $this->filter($request);
        $rows = $this->visits->search($filter, 1, null);
        $response = new StreamedResponse(static function () use ($rows): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['first_seen', 'last_seen', 'voucher', 'device_mac', 'ip', 'site', 'lookups'], escape: '');
            foreach ($rows as $row) {
                fputcsv($out, [$row['first_seen'], $row['last_seen'], $row['username'], $row['mac'], $row['ip'], $row['domain'], $row['hits']], escape: '');
            }
            fclose($out);
        });
        $response->headers->set('Content-Type', 'text/csv; charset=utf-8');
        $response->headers->set('Content-Disposition', sprintf('attachment; filename="site-visits-%s-to-%s.csv"', $filter['from'], $filter['to']));

        return $response;
    }

    #[Route('/site-visits/settings', name: 'grase_site_visits_settings', methods: ['POST'])]
    #[IsGranted('ROLE_SUPERADMIN')]
    public function settingsAction(Request $request, SettingsUtils $settings, EntityManagerInterface $em, LoggerInterface $auditLogger): Response
    {
        if (!$this->isCsrfTokenValid('site-visits-settings', (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token');
        }
        $days = $request->request->getInt('days');
        if ($days < 1 || $days > SiteVisits::MAX_DAYS) {
            $this->addFlash('danger', $this->translator->trans('site_visits.settings.days_invalid', ['max' => SiteVisits::MAX_DAYS]));

            return $this->redirectToRoute('grase_site_visits');
        }
        $enabled = $request->request->getBoolean('enabled');
        $settings->setSettingValue(Setting::SITE_VISITS_ENABLED, $enabled);
        $settings->setSettingValue(Setting::SITE_VISITS_DAYS, $days);
        $em->flush();
        $auditLogger->info('site_visits.settings.saved_audit', ['enabled' => $enabled, 'days' => $days]);
        $this->addFlash('success', $this->translator->trans('site_visits.settings.saved'));

        return $this->redirectToRoute('grase_site_visits');
    }
}
