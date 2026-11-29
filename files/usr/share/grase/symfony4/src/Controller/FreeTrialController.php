<?php

namespace App\Controller;

use App\Util\FreeTrial;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Settings > Free trial: a few free minutes per device per day
 */
#[IsGranted('ROLE_SUPERADMIN')]
class FreeTrialController extends AbstractController
{
    #[Route('/settings/free-trial', name: 'grase_free_trial', methods: ['GET', 'POST'])]
    public function indexAction(Request $request, FreeTrial $trial, TranslatorInterface $translator): Response
    {
        $errors = [];
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('free-trial', (string) $request->request->get('_token'))) {
                throw $this->createAccessDeniedException('Invalid CSRF token');
            }
            $minutes = $request->request->getInt('minutes');
            $speed = static function (mixed $value): ?int {
                $value = trim((string) $value);

                return '' === $value ? null : (int) $value;
            };
            $down = $speed($request->request->get('down'));
            $up = $speed($request->request->get('up'));
            if ($minutes < 1 || $minutes > 240) {
                $errors[] = $translator->trans('free_trial.error.minutes');
            }
            foreach ([$down, $up] as $kbps) {
                if (null !== $kbps && ($kbps < 8 || $kbps > 10000000)) {
                    $errors[] = $translator->trans('free_trial.error.speed');
                    break;
                }
            }
            if ([] === $errors) {
                $trial->save($request->request->getBoolean('enabled'), $minutes, $down, $up, $this->getUser()?->getUserIdentifier());
                $this->addFlash('success', $translator->trans('free_trial.saved'));

                return $this->redirectToRoute('grase_free_trial');
            }
        }

        return $this->render('free_trial/index.html.twig', [
            'status' => $trial->status(),
            'today'  => $trial->devicesToday(),
            'errors' => $errors,
        ]);
    }
}
