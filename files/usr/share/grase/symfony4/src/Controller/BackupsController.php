<?php

namespace App\Controller;

use App\Backup\BackupManager;
use App\Health\HealthChecks;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Admin > Backups: the nightly backups and those made before upgrades; back up now; download
 */
#[IsGranted('ROLE_SUPERADMIN')]
class BackupsController extends AbstractController
{
    public function __construct(
        private readonly BackupManager $backups,
        private readonly TranslatorInterface $translator,
        private readonly LoggerInterface $auditLogger,
    ) {
    }

    #[Route('/backups', name: 'grase_backups', methods: ['GET'])]
    public function indexAction(HealthChecks $health): Response
    {
        $status = array_values(array_filter($health->run(false), static fn (array $c) => 'backup' === $c['check']))[0] ?? null;

        return $this->render('backups/index.html.twig', [
            'backups' => $this->backups->list(),
            'status'  => $status,
        ]);
    }

    #[Route('/backups/run', name: 'grase_backups_run', methods: ['POST'])]
    public function runAction(Request $request): Response
    {
        $this->checkToken($request);
        $error = $this->backups->backupNow();
        $this->auditLogger->info('backups.run_audit', ['ok' => null === $error]);
        null === $error
            ? $this->addFlash('success', $this->translator->trans('backups.run.done'))
            : $this->addFlash('danger', $this->translator->trans('backups.run.failed', ['error' => $error]));

        return $this->redirectToRoute('grase_backups');
    }

    #[Route('/backups/download', name: 'grase_backups_download', methods: ['POST'])]
    public function downloadAction(Request $request): Response
    {
        $this->checkToken($request);
        $kind = (string) $request->request->get('kind');
        $name = (string) $request->request->get('name');
        $known = array_filter($this->backups->list() ?? [], static fn (array $b) => $b['kind'] === $kind && $b['name'] === $name);
        if (!in_array($kind, BackupManager::KINDS, true) || !BackupManager::validName($name) || [] === $known) {
            throw $this->createNotFoundException();
        }
        $this->auditLogger->info('backups.download_audit', ['backup' => $kind . '/' . $name]);
        $backups = $this->backups;
        $response = new StreamedResponse(static function () use ($backups, $kind, $name): void {
            $out = fopen('php://output', 'wb');
            $backups->download($kind, $name, $out);
            fclose($out);
        });
        $response->headers->set('Content-Type', 'application/x-tar');
        $response->headers->set('Content-Disposition', sprintf('attachment; filename="ht-hotspot-backup-%s.tar"', $name));
        $response->headers->set('Cache-Control', 'no-store');
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        return $response;
    }

    private function checkToken(Request $request): void
    {
        if (!$this->isCsrfTokenValid('backups', (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token');
        }
    }
}
