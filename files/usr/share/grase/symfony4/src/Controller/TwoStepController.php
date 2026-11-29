<?php

namespace App\Controller;

use App\Security\Totp;
use App\Security\TwoStep;
use App\Security\TwoStepSubscriber;
use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QRMarkupSVG;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Two-step login: the code page after the password, and each staff member's
 * own setup page (Account > Two-step login)
 */
#[IsGranted('IS_AUTHENTICATED_FULLY')]
class TwoStepController extends AbstractController
{
    private const MAX_ATTEMPTS = 5;
    private const PENDING_SECRET = 'two_step_new_secret';

    public function __construct(
        private readonly TwoStep $twoStep,
        private readonly TranslatorInterface $translator,
    ) {
    }

    private function username(): string
    {
        return (string) $this->getUser()?->getUserIdentifier();
    }

    #[Route('/login/two-step', name: 'grase_two_step_verify', methods: ['GET', 'POST'])]
    public function verifyAction(Request $request): Response
    {
        $session = $request->getSession();
        if ($session->get(TwoStepSubscriber::SESSION_KEY) !== TwoStepSubscriber::VERIFY) {
            return $this->redirectToRoute('grase_radmin_homepage');
        }
        $error = null;
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('two-step-verify', (string) $request->request->get('_token'))) {
                throw $this->createAccessDeniedException('Invalid CSRF token');
            }
            $result = $this->twoStep->verify($this->username(), (string) $request->request->get('code'));
            if (null !== $result) {
                $session->remove(TwoStepSubscriber::SESSION_KEY);
                $session->remove('two_step_attempts');
                $session->migrate(true);
                if ('recovery' === $result) {
                    $this->addFlash('warning', $this->translator->trans('two_step.recovery_used', ['count' => $this->twoStep->recoveryCodesLeft($this->username())]));
                }

                return $this->redirectToRoute('grase_radmin_homepage');
            }
            $attempts = (int) $session->get('two_step_attempts', 0) + 1;
            $session->set('two_step_attempts', $attempts);
            if ($attempts >= self::MAX_ATTEMPTS) {
                // Start again from the password
                return $this->redirectToRoute('_grase_logout');
            }
            $error = $this->translator->trans('two_step.verify.wrong', ['left' => self::MAX_ATTEMPTS - $attempts]);
        }

        return $this->render('two_step/verify.html.twig', ['error' => $error]);
    }

    #[Route('/account/two-step', name: 'grase_account_two_step', methods: ['GET'])]
    public function accountAction(Request $request): Response
    {
        $username = $this->username();
        $secret = $request->getSession()->get(self::PENDING_SECRET);

        return $this->render('two_step/account.html.twig', [
            'enabled'   => $this->twoStep->isEnabled($username),
            'required'  => $this->twoStep->isRequired(),
            'codesLeft' => $this->twoStep->recoveryCodesLeft($username),
            'setup'     => is_string($secret) ? [
                'secret' => trim(chunk_split($secret, 4, ' ')),
                'qr'     => $this->qr(Totp::uri($secret, $username, TwoStep::ISSUER)),
            ] : null,
        ]);
    }

    #[Route('/account/two-step/start', name: 'grase_account_two_step_start', methods: ['POST'])]
    public function startAction(Request $request): Response
    {
        $this->checkToken($request);
        $request->getSession()->set(self::PENDING_SECRET, Totp::generateSecret());

        return $this->redirectToRoute('grase_account_two_step');
    }

    #[Route('/account/two-step/confirm', name: 'grase_account_two_step_confirm', methods: ['POST'])]
    public function confirmAction(Request $request): Response
    {
        $this->checkToken($request);
        $session = $request->getSession();
        $secret = $session->get(self::PENDING_SECRET);
        if (!is_string($secret)) {
            return $this->redirectToRoute('grase_account_two_step');
        }
        $codes = $this->twoStep->enable($this->username(), $secret, (string) $request->request->get('code'));
        if (null === $codes) {
            $this->addFlash('danger', $this->translator->trans('two_step.setup.wrong'));

            return $this->redirectToRoute('grase_account_two_step');
        }
        $session->remove(self::PENDING_SECRET);

        return $this->render('two_step/recovery_codes.html.twig', ['codes' => $codes]);
    }

    #[Route('/account/two-step/disable', name: 'grase_account_two_step_disable', methods: ['POST'])]
    public function disableAction(Request $request): Response
    {
        $this->checkToken($request);
        if ($this->twoStep->isRequired()) {
            $this->addFlash('danger', $this->translator->trans('two_step.disable.required'));
        } elseif (null === $this->twoStep->verify($this->username(), (string) $request->request->get('code'))) {
            $this->addFlash('danger', $this->translator->trans('two_step.disable.wrong'));
        } else {
            $this->twoStep->disable($this->username());
            $this->addFlash('success', $this->translator->trans('two_step.disable.done'));
        }

        return $this->redirectToRoute('grase_account_two_step');
    }

    private function checkToken(Request $request): void
    {
        if (!$this->isCsrfTokenValid('two-step-account', (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token');
        }
    }

    private function qr(string $data): string
    {
        return (new QRCode(new QROptions([
            'outputInterface'  => QRMarkupSVG::class,
            'outputBase64'     => false,
            'eccLevel'         => EccLevel::M,
            'addQuietzone'     => true,
            'quietzoneSize'    => 2,
            'svgAddXmlHeader'  => false,
            'drawLightModules' => false,
        ])))->render($data);
    }
}
