<?php

namespace App\Controller;

use App\Network\WalledGarden;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Settings > Walled garden: sites customers can open before they log in
 */
#[IsGranted('ROLE_SUPERADMIN')]
class WalledGardenController extends AbstractController
{
    private const CSRF = 'walled-garden';

    public function __construct(
        private readonly WalledGarden $garden,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('/settings/walled-garden', name: 'grase_walled_garden', methods: ['GET'])]
    public function indexAction(): Response
    {
        return $this->render('walled_garden/index.html.twig', [
            'entries'        => $this->garden->entries(),
            'builtIn'        => $this->garden->builtIn(),
            'restartPending' => $this->garden->restartPending(),
            'max'            => WalledGarden::MAX_ENTRIES,
        ]);
    }

    #[Route('/settings/walled-garden/add', name: 'grase_walled_garden_add', methods: ['POST'])]
    public function addAction(Request $request): Response
    {
        $this->checkToken($request);
        $input = (string) $request->request->get('entry', '');
        $result = $this->garden->add($input);
        if ($result['ok']) {
            $this->addFlash('success', $this->translator->trans('walled_garden.added', ['entry' => $result['entry']]));
        } else {
            $this->addFlash('danger', $this->translator->trans($result['error'], ['entry' => $result['entry'] ?? $input, 'max' => WalledGarden::MAX_ENTRIES]));
        }

        return $this->redirectToRoute('grase_walled_garden');
    }

    #[Route('/settings/walled-garden/remove', name: 'grase_walled_garden_remove', methods: ['POST'])]
    public function removeAction(Request $request): Response
    {
        $this->checkToken($request);
        $entry = (string) $request->request->get('entry', '');
        $result = $this->garden->remove($entry);
        if ($result['ok']) {
            $this->addFlash('success', $this->translator->trans('walled_garden.removed', ['entry' => $entry]));
        } else {
            $this->addFlash('danger', $this->translator->trans($result['error'], ['entry' => $entry]));
        }

        return $this->redirectToRoute('grase_walled_garden');
    }

    #[Route('/settings/walled-garden/restart', name: 'grase_walled_garden_restart', methods: ['POST'])]
    public function restartAction(Request $request): Response
    {
        $this->checkToken($request);
        if ($this->garden->restartGateway()) {
            $this->addFlash('success', $this->translator->trans('walled_garden.restarted'));
        } else {
            $this->addFlash('danger', $this->translator->trans('walled_garden.error.restart'));
        }

        return $this->redirectToRoute('grase_walled_garden');
    }

    private function checkToken(Request $request): void
    {
        if (!$this->isCsrfTokenValid(self::CSRF, (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token');
        }
    }
}
