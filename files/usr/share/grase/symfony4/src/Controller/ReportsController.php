<?php

namespace App\Controller;

use App\Util\UsageReports;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Usage reports: data, sessions and users over the last 7, 30 or 90 days
 */
#[Route('/reports', name: 'grase_reports')]
#[IsGranted('ROLE_ADMIN')]
class ReportsController extends AbstractController
{
    public function __construct(private readonly UsageReports $reports)
    {
    }

    #[Route('', name: '')]
    public function indexAction(Request $request): Response
    {
        $days = UsageReports::normaliseRange($request->query->getInt('days', UsageReports::DEFAULT_RANGE));
        $from = $this->reports->rangeStart($days);
        $daily = $this->reports->daily($from, $days);

        return $this->render('reports/index.html.twig', [
            'days'     => $days,
            'ranges'   => UsageReports::RANGES,
            'from'     => $from,
            'totals'   => $this->reports->totals($from),
            'daily'    => $daily,
            'hourly'   => $this->reports->hourly($from),
            'topUsers' => $this->reports->topUsers($from),
            'groups'   => $this->reports->groups($from),
        ]);
    }

    #[Route('.csv', name: '_csv')]
    public function csvAction(Request $request): StreamedResponse
    {
        $days = UsageReports::normaliseRange($request->query->getInt('days', UsageReports::DEFAULT_RANGE));
        $from = $this->reports->rangeStart($days);
        $daily = $this->reports->daily($from, $days);

        $response = new StreamedResponse(static function () use ($daily): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['date', 'sessions', 'users', 'download_bytes', 'upload_bytes', 'session_seconds'], escape: '');
            foreach ($daily as $row) {
                fputcsv($out, [$row['day'], $row['sessions'], $row['users'], $row['download'], $row['upload'], $row['seconds']], escape: '');
            }
            fclose($out);
        });
        $response->headers->set('Content-Type', 'text/csv; charset=utf-8');
        $response->headers->set('Content-Disposition', sprintf(
            'attachment; filename="usage-%s-to-%s.csv"',
            $from->format('Y-m-d'),
            (new \DateTimeImmutable('today'))->format('Y-m-d')
        ));

        return $response;
    }
}
