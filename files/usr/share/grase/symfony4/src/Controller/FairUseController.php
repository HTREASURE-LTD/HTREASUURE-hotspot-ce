<?php

namespace App\Controller;

use App\Network\FairUse;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Settings > Fair use
 */
#[IsGranted('ROLE_SUPERADMIN')]
class FairUseController extends AbstractController
{
    public function __construct(private readonly FairUse $fairUse, private readonly TranslatorInterface $translator)
    {
    }

    #[Route('/settings/fair-use', name: 'grase_fair_use', methods: ['GET', 'POST'])]
    public function indexAction(Request $request): Response
    {
        if ($request->isMethod('POST')) {
            $this->checkToken($request);
            $r = $request->request;
            $this->fairUse->save([
                'enabled'        => $r->getBoolean('enabled'),
                'mb_per_hour'    => $r->getInt('mb_per_hour'),
                'slow_down_kbps' => $r->getInt('slow_down_kbps'),
                'slow_up_kbps'   => $r->getInt('slow_up_kbps'),
                'slow_minutes'   => $r->getInt('slow_minutes'),
                'when'           => (string) $r->get('when'),
                'line_mbps'      => $r->getInt('line_mbps'),
                'busy_percent'   => $r->getInt('busy_percent'),
            ]);
            $this->addFlash('success', $this->translator->trans('fair_use.saved'));

            return $this->redirectToRoute('grase_fair_use');
        }

        return $this->render('fair_use/index.html.twig', [
            'config' => $this->fairUse->config(),
            'active' => $this->fairUse->active(),
            'recent' => $this->fairUse->recent(30),
        ]);
    }

    #[Route('/settings/fair-use/restore', name: 'grase_fair_use_restore', methods: ['POST'])]
    public function restoreAction(Request $request): Response
    {
        $this->checkToken($request);
        $this->fairUse->restoreNow($request->request->getInt('id'))
            ? $this->addFlash('success', $this->translator->trans('fair_use.restored'))
            : $this->addFlash('danger', $this->translator->trans('fair_use.restore_failed'));

        return $this->redirectToRoute('grase_fair_use');
    }

    private function checkToken(Request $request): void
    {
        if (!$this->isCsrfTokenValid('fair-use', (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token');
        }
    }
}
