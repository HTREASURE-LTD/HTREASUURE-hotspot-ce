<?php

namespace App\Controller;

use App\Entity\Setting;
use App\Payment\PaymentService;
use App\Util\RememberedDevices;
use App\Util\AutoCreateUser;
use App\Util\PortalBranding;
use App\Util\SettingsUtils;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * This controller is for all the UAM related functions (login for the client side of the hotspot)
 */
class UamController extends AbstractController
{
    /** @var TranslatorInterface */
    protected $translator;

    /** @var SettingsUtils */
    protected $settingsUtils;

    /**
     * @var EntityManagerInterface
     */
    private $em;

    /**
     * UserController constructor.
     *
     * @param TranslatorInterface    $translator
     * @param SettingsUtils          $settingsUtils
     * @param EntityManagerInterface $entityManager
     */
    public function __construct(TranslatorInterface $translator, SettingsUtils $settingsUtils, EntityManagerInterface $entityManager, private readonly \App\Sms\TermiiSms $termii, private readonly \App\Payment\PromoCodes $promoCodes)
    {
        $this->translator = $translator;
        $this->settingsUtils = $settingsUtils;
        $this->em = $entityManager;
    }

    /**
     * The basic uam login page, just displays the login forms etc (customised based on settings)
     *
     * @param Request $request
     *
     * @return RedirectResponse|\Symfony\Component\HttpFoundation\Response
     */
    public function uamAction(Request $request, PortalBranding $branding, PaymentService $payments, RememberedDevices $devices)
    {
        $result = $request->query->get('res');
        $userUrl = $this->cleanUserUrl($request->query->get('userurl'));
        $challenge = $request->query->get('challenge');

        // Check if we have a result or if we need to redirect through the prelogin
        if (!in_array($result, ['notyet', 'already', 'failed', 'success', 'logoff'], true)) {
            // Redirect to CoovaChilli's prelogin on the hotspot LAN address. Never
            // trust the Host header here (it would allow an open redirect).
            $lanIp = $this->settingsUtils->getSettingValue(Setting::NETWORK_LAN_IP);
            if (!filter_var($lanIp, FILTER_VALIDATE_IP)) {
                $lanIp = filter_var($request->getHost(), FILTER_VALIDATE_IP) ?: '10.1.0.1';
            }

            return new RedirectResponse('http://' . $lanIp . ':3990/prelogin');
        }

        return $this->renderPortal($branding, false, $payments, $request, $devices);
    }

    /**
     * Admin-only preview of the portal (Settings > Portal), never talks to CoovaChilli
     */
    public function previewAction(PortalBranding $branding, PaymentService $payments, RememberedDevices $devices): Response
    {
        return $this->renderPortal($branding, true, $payments, null, $devices);
    }

    /**
     * The portal logo. Public: clients see it before they log in.
     */
    public function logoAction(PortalBranding $branding): Response
    {
        $path = $branding->logoPath();
        if (null === $path) {
            throw $this->createNotFoundException();
        }
        $response = new BinaryFileResponse($path);
        $response->headers->set('Content-Type', (string) $branding->logoMimeType());
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->setPublic();
        $response->setMaxAge(300);

        return $response;
    }

    /** Voucher by SMS is on (Settings > SMS): the pay form asks for a phone number */
    private function smsEnabled(): bool
    {
        return $this->termii->isEnabled();
    }

    private function renderPortal(PortalBranding $branding, bool $preview, PaymentService $payments, ?Request $request = null, ?RememberedDevices $devices = null): Response
    {
        $freeLoginEnabled = strlen((string) $this->settingsUtils->getSettingValue(Setting::AUTO_CREATE_GROUP)) > 0;
        $plans = $payments->isEnabled() ? $payments->plans(true) : [];

        return $this->render('portal/login.html.twig', [
            'portal'           => $branding->forPortal(),
            'freeLoginEnabled' => $freeLoginEnabled,
            // "Try free for N minutes" when the free login is the daily trial
            'freeTrialMinutes' => $freeLoginEnabled && \App\Util\FreeTrial::GROUP_NAME === $this->settingsUtils->getSettingValue(Setting::AUTO_CREATE_GROUP)
                ? (int) ($this->settingsUtils->getSettingValue(Setting::FREE_TRIAL_MINUTES) ?: \App\Util\FreeTrial::DEFAULT_MINUTES) : null,
            'preview'          => $preview,
            'plans'            => $plans,
            'gateways'         => $plans ? $payments->availableGateways() : [],
            // Customer feedback is on unless switched off in Reports > Feedback
            'feedbackEnabled'  => !$preview && (null === $this->settingsUtils->getSettingValue(Setting::FEEDBACK_ENABLED) || (bool) $this->settingsUtils->getSettingValue(Setting::FEEDBACK_ENABLED)),
            'smsVoucher'       => $plans && $this->smsEnabled(),
            'smsDelivery'      => $this->termii->delivery(),
            // "Have a promo code?" only while a code can be used
            'promoCodes'       => $plans && $this->promoCodes->anyUsable(\App\Util\OpeningHours::serverNow()),
            // CoovaChilli puts the device's MAC and IP in the portal URL; kept with the payment
            'client'           => ['mac' => (string) $request?->query->get('mac'), 'ip' => (string) $request?->query->get('ip')],
            'rememberDevices'  => (bool) $devices?->isEnabled(),
        ]);
    }

    /**
     * Process "automatic" free login (auto mac login, also known as "Accept TOS login")
     * This needs to be a JSON response with a JSONP callback
     *
     * @param Request $request
     *
     * @return JsonResponse
     */
    public function tosLoginAction(Request $request)
    {
        $callback = $request->query->get('callback');
        $jsonResponse = new JsonResponse();
        try {
            // Validates the callback is a safe JavaScript identifier
            $jsonResponse->setCallback($callback);
        } catch (\InvalidArgumentException) {
            return new JsonResponse(['success' => false, 'error' => 'invalid callback'], JsonResponse::HTTP_BAD_REQUEST);
        }

        $jsonResponse->setData((new AutoCreateUser())->autoMacUser($this->settingsUtils, $request, $this->em));

        return $jsonResponse;
    }

    /**
     * Ensure if a logout url is the last url used, that we don't use it as the userUrl
     *
     * @param $userUrl
     *
     * @return string
     */
    private function cleanUserUrl($userUrl)
    {
        if ('http://logout/' === $userUrl || 'http://1.0.0.0/' === $userUrl) {
            return '';
        }

        return $userUrl;
    }
}
