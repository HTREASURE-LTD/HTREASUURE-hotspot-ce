<?php

namespace App\Controller;

use App\Entity\Setting;
use App\Payment\PaymentException;
use App\Payment\PaymentService;
use App\Payment\PromoCodes;
use App\Sms\TermiiSms;
use App\Sms\VoucherSms;
use App\Util\OpeningHours;
use App\Util\PortalBranding;
use App\Util\SettingsUtils;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Buying access on the captive portal: the customer picks a plan, pays on the
 * provider's checkout page, comes back here and gets a voucher. Public pages:
 * customers are not logged in to the hotspot yet.
 */
class PortalPaymentController extends AbstractController
{
    public function __construct(
        private readonly PaymentService $payments,
        private readonly PortalBranding $branding,
        private readonly SettingsUtils $settings,
        private readonly LoggerInterface $logger,
        private readonly VoucherSms $sms,
        private readonly PromoCodes $promoCodes,
    ) {
    }

    #[Route('/uam/pay', name: 'grase_uam_pay', methods: ['POST'])]
    public function payAction(
        Request $request,
        #[Autowire(service: 'limiter.portal_payment')] RateLimiterFactory $limiter,
    ): Response {
        if (!$this->isCsrfTokenValid('portal-pay', (string) $request->request->get('_token'))) {
            return $this->result(null, 'error_expired', Response::HTTP_BAD_REQUEST);
        }
        if (!$limiter->create($request->getClientIp() ?? 'unknown')->consume()->isAccepted()) {
            return $this->result(null, 'error_too_many', Response::HTTP_TOO_MANY_REQUESTS);
        }
        if (!$this->payments->isEnabled()) {
            return $this->result(null, 'error_unavailable', Response::HTTP_BAD_REQUEST);
        }

        $plan = $this->payments->plan($request->request->getInt('plan'));
        $gateways = $this->payments->availableGateways();
        $provider = (string) $request->request->get('provider', array_key_first($gateways));
        $email = trim((string) $request->request->get('email'));
        if (null === $plan || !$plan['active'] || null === $plan['group_name'] || !isset($gateways[$provider])) {
            return $this->result(null, 'error_choose_plan', Response::HTTP_BAD_REQUEST);
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 254) {
            return $this->result(null, 'error_email', Response::HTTP_BAD_REQUEST);
        }
        // Optional: add the plan to an existing voucher instead of a new one
        $topup = trim((string) $request->request->get('topup'));
        if ('' !== $topup && (mb_strlen($topup) > 64 || !$this->payments->canTopUp($topup))) {
            return $this->result(null, 'error_topup_voucher', Response::HTTP_BAD_REQUEST);
        }

        // Optional: the voucher by SMS too
        $phone = null;
        $phoneInput = trim((string) $request->request->get('phone'));
        if ($this->sms->isEnabled() && '' !== $phoneInput) {
            $phone = TermiiSms::normalisePhone($phoneInput);
            if (null === $phone) {
                return $this->result(null, 'error_phone', Response::HTTP_BAD_REQUEST);
            }
        }

        // Optional: a promo code
        $promo = null;
        $promoInput = trim((string) $request->request->get('promo'));
        if ('' !== $promoInput) {
            $promo = mb_strlen($promoInput) > 64 ? 'unknown' : $this->promoCodes->apply($promoInput, $plan, OpeningHours::serverNow());
            if (is_string($promo)) {
                return $this->result(null, 'error_promo_' . $promo, Response::HTTP_BAD_REQUEST);
            }
        }

        $payment = $this->payments->createPayment(
            $plan,
            $provider,
            $email,
            (string) $request->request->get('mac'),
            (string) $request->request->get('ip') ?: $request->getClientIp(),
            '' === $topup ? null : $topup,
            $phone,
            $promo,
        );
        $returnUrl = $this->generateUrl('grase_uam_pay_return', ['reference' => $payment['reference']], UrlGeneratorInterface::ABSOLUTE_URL);
        $returnUrl = $this->onLanAddress($returnUrl, $request);

        try {
            $checkout = $gateways[$provider]->initialize($payment, $returnUrl, $this->branding->forPortal()['name']);
        } catch (PaymentException $e) {
            $this->logger->error('Could not start payment', ['reference' => $payment['reference'], 'error' => $e->getMessage()]);
            $this->payments->markFailed($payment['reference'], $e->getMessage());

            return $this->result($this->payments->payment($payment['reference']), 'error_start', Response::HTTP_BAD_GATEWAY);
        }

        return new RedirectResponse($checkout);
    }

    /**
     * The provider sends the customer back here (Paystack adds ?reference=,
     * Flutterwave ?status=&tx_ref=); the query string is ignored and the payment
     * is verified with the provider's API
     */
    #[Route('/uam/pay/{reference}', name: 'grase_uam_pay_return', requirements: ['reference' => 'HT-[0-9A-F]{20}'], methods: ['GET'])]
    public function returnAction(string $reference): Response
    {
        $payment = $this->payments->complete($reference) ?? throw $this->createNotFoundException();

        return $this->result($payment);
    }

    /**
     * Provider webhooks (need the hotspot to be reachable from the internet;
     * the customer's return to the portal works without them)
     */
    #[Route('/payment-webhook/{provider}', name: 'grase_payment_webhook', requirements: ['provider' => 'paystack|flutterwave'], methods: ['POST'])]
    public function webhookAction(string $provider, Request $request): Response
    {
        $reference = $this->payments->gateway($provider)?->webhookReference($request);
        if (null === $reference) {
            return new Response('invalid', Response::HTTP_BAD_REQUEST);
        }
        $this->payments->complete($reference);

        return new Response('ok');
    }

    private function result(?array $payment, ?string $error = null, int $status = Response::HTTP_OK): Response
    {
        $password = $payment ? $this->payments->voucherPassword($payment) : null;
        $response = $this->render('portal/payment.html.twig', [
            'portal'   => $this->branding->forPortal(),
            'payment'  => $payment,
            'password' => $password,
            'error'    => $error,
            'smsTo'    => $payment && VoucherSms::SENT === ($payment['sms_status'] ?? null) ? TermiiSms::maskPhone((string) $payment['phone']) : null,
            // sms, whatsapp or both: what got through
            'smsVia'   => $payment ? implode('_', TermiiSms::sentChannels($payment['sms_message'] ?? null)) : null,
        ], new Response(status: $status));
        // Credentials on the page: keep it out of caches
        $response->headers->set('Cache-Control', 'no-store');
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }

    /**
     * The return URL must use the hotspot LAN address: customers are not online
     * yet and only reach the gateway there
     */
    private function onLanAddress(string $url, Request $request): string
    {
        $lanIp = (string) $this->settings->getSettingValue(Setting::NETWORK_LAN_IP);
        if (!filter_var($lanIp, FILTER_VALIDATE_IP)) {
            return $url;
        }
        $parts = parse_url($url);

        return 'http://' . $lanIp . ($parts['path'] ?? '/');
    }
}
