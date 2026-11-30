<?php

namespace App\Controller;

use App\Entity\Setting;
use App\Feedback\Feedback;
use App\Util\SettingsUtils;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Customer feedback: sent from the portal by online customers; read in Reports > Feedback
 */
class FeedbackController extends AbstractController
{
    public function __construct(private readonly Feedback $feedback)
    {
    }

    #[Route('/uam/feedback', name: 'grase_uam_feedback', methods: ['POST'])]
    public function submitAction(
        Request $request,
        #[Autowire(service: 'limiter.portal_feedback')] RateLimiterFactory $limiter,
    ): JsonResponse {
        $headers = ['Cache-Control' => 'no-store'];
        if (!$this->feedback->isEnabled() || !$this->isCsrfTokenValid('portal-feedback', (string) $request->request->get('_token'))) {
            return $this->json(['ok' => false, 'error' => 'feedback_failed'], 400, $headers);
        }
        if (!$limiter->create($request->getClientIp() ?? 'unknown')->consume()->isAccepted()) {
            return $this->json(['ok' => false, 'error' => 'feedback_failed'], 429, $headers);
        }
        $error = $this->feedback->submit(
            $request->getClientIp(),
            $request->request->getInt('rating'),
            mb_substr((string) $request->request->get('comment'), 0, 2000)
        );

        return null === $error
            ? $this->json(['ok' => true], 200, $headers)
            : $this->json(['ok' => false, 'error' => 'feedback_failed'], 400, $headers);
    }

    #[Route('/feedback', name: 'grase_feedback', methods: ['GET'])]
    #[IsGranted('ROLE_ADMIN')]
    public function indexAction(Request $request): Response
    {
        $filter = (string) $request->query->get('show', 'all');
        $recent = match ($filter) {
            'low'      => $this->feedback->recent(100, 2),
            'comments' => $this->feedback->recent(100, null, true),
            default    => $this->feedback->recent(100),
        };

        return $this->render('feedback/index.html.twig', [
            'summary' => $this->feedback->summary(30),
            'weekly'  => $this->feedback->weekly(8),
            'recent'  => $recent,
            'filter'  => in_array($filter, ['low', 'comments'], true) ? $filter : 'all',
            'enabled' => $this->feedback->isEnabled(),
        ]);
    }

    #[Route('/feedback/settings', name: 'grase_feedback_settings', methods: ['POST'])]
    #[IsGranted('ROLE_SUPERADMIN')]
    public function settingsAction(Request $request, SettingsUtils $settings, EntityManagerInterface $em, TranslatorInterface $translator): Response
    {
        if (!$this->isCsrfTokenValid('feedback-settings', (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token');
        }
        $settings->setSettingValue(Setting::FEEDBACK_ENABLED, $request->request->getBoolean('enabled'));
        $em->flush();
        $this->addFlash('success', $translator->trans('feedback.saved'));

        return $this->redirectToRoute('grase_feedback');
    }
}
