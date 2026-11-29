<?php

namespace App\Controller;

use App\Network\BlockedSites;
use App\Util\PortalBranding;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Settings > Blocked sites, and the page customers see when they open one
 */
class BlockedSitesController extends AbstractController
{
    private const CSRF = 'blocked-sites';

    public function __construct(
        private readonly BlockedSites $blocked,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('/settings/blocked-sites', name: 'grase_blocked_sites', methods: ['GET'])]
    #[IsGranted('ROLE_SUPERADMIN')]
    public function indexAction(Request $request): Response
    {
        $search = mb_substr(trim((string) $request->query->get('q', '')), 0, 100);

        return $this->render('blocked_sites/index.html.twig', [
            'sites'   => $this->blocked->all($search),
            'total'   => $this->blocked->count(),
            'search'  => $search,
            'presets' => BlockedSites::PRESETS,
            'counts'  => $this->blocked->presetCounts(),
            'max'     => BlockedSites::MAX_ENTRIES,
        ]);
    }

    #[Route('/settings/blocked-sites/add', name: 'grase_blocked_sites_add', methods: ['POST'])]
    #[IsGranted('ROLE_SUPERADMIN')]
    public function addAction(Request $request): Response
    {
        $this->checkToken($request);
        $preset = (string) $request->request->get('preset', '');
        if ('' !== $preset) {
            if (!isset(BlockedSites::PRESETS[$preset])) {
                throw $this->createNotFoundException();
            }
            $inputs = BlockedSites::PRESETS[$preset];
            $category = $preset;
        } else {
            $inputs = preg_split('/[\s,]+/', mb_substr((string) $request->request->get('domains', ''), 0, 20000)) ?: [];
            $category = null;
        }
        $result = $this->blocked->add($inputs, $category, $this->getUser()?->getUserIdentifier());
        $this->report($result);

        return $this->redirectToRoute('grase_blocked_sites');
    }

    #[Route('/settings/blocked-sites/remove', name: 'grase_blocked_sites_remove', methods: ['POST'])]
    #[IsGranted('ROLE_SUPERADMIN')]
    public function removeAction(Request $request): Response
    {
        $this->checkToken($request);
        $preset = (string) $request->request->get('preset', '');
        if ('' !== $preset) {
            $domains = BlockedSites::PRESETS[$preset] ?? throw $this->createNotFoundException();
        } else {
            $domains = [(string) $request->request->get('domain', '')];
        }
        $result = $this->blocked->remove($domains);
        if ($result['ok']) {
            $this->addFlash('success', $this->translator->trans('blocked_sites.removed', ['count' => $result['removed']]));
        } else {
            $this->addFlash('danger', $this->translator->trans($result['error']));
        }

        return $this->redirectToRoute('grase_blocked_sites');
    }

    /**
     * What a customer sees after opening a blocked plain-HTTP site (Apache sends
     * requests for other names arriving at the gateway here)
     */
    #[Route('/blocked', name: 'grase_blocked_page', methods: ['GET'])]
    public function blockedPageAction(Request $request, PortalBranding $branding): Response
    {
        $site = strtolower((string) $request->query->get('site', ''));
        $site = preg_replace('/:\d+$/', '', $site) ?? '';
        if (1 !== preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', $site)) {
            $site = null;
        }
        $response = $this->render('portal/blocked.html.twig', ['portal' => $branding->forPortal(), 'site' => $site]);
        $response->setStatusCode(Response::HTTP_FORBIDDEN);
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }

    /**
     * @param array{ok: bool, added: string[], invalid: string[], protected: string[], duplicate: string[], error?: string} $result
     */
    private function report(array $result): void
    {
        if (isset($result['error'])) {
            $this->addFlash('danger', $this->translator->trans($result['error'], ['max' => BlockedSites::MAX_ENTRIES]));

            return;
        }
        if ([] !== $result['added']) {
            $this->addFlash('success', $this->translator->trans('blocked_sites.added', ['count' => count($result['added'])]));
        }
        if ([] !== $result['invalid']) {
            $this->addFlash('danger', $this->translator->trans('blocked_sites.error.invalid', ['list' => implode(', ', array_slice($result['invalid'], 0, 5))]));
        }
        if ([] !== $result['protected']) {
            $this->addFlash('warning', $this->translator->trans('blocked_sites.error.protected', ['list' => implode(', ', array_slice($result['protected'], 0, 5))]));
        }
        if ([] !== $result['duplicate'] && [] === $result['added']) {
            $this->addFlash('info', $this->translator->trans('blocked_sites.error.duplicate', ['list' => implode(', ', array_slice($result['duplicate'], 0, 5))]));
        }
    }

    private function checkToken(Request $request): void
    {
        if (!$this->isCsrfTokenValid(self::CSRF, (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token');
        }
    }
}
