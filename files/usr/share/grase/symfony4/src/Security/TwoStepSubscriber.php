<?php

namespace App\Security;

use App\Entity\Radmin\User as StaffUser;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

/**
 * Enforces two-step login: after the password, nothing but the code page (or,
 * when two-step login is required and not set up yet, the setup page) opens
 * until it is done.
 */
class TwoStepSubscriber implements EventSubscriberInterface
{
    public const SESSION_KEY = 'two_step';
    public const VERIFY = 'verify';

    /** Routes that work while the second step is pending */
    private const ALWAYS = ['_grase_login', '_grase_security_check', '_grase_logout'];
    private const VERIFY_ROUTES = ['grase_two_step_verify'];
    /** Public customer pages (captive portal, payments, blocked page): no staff checks */
    private const CUSTOMER_PATHS = '#^/(uam|payment-webhook|blocked)(/|$)#';
    private const SETUP_ROUTES = ['grase_account_two_step', 'grase_account_two_step_start', 'grase_account_two_step_confirm'];

    public function __construct(
        private readonly TwoStep $twoStep,
        private readonly Security $security,
        private readonly UrlGeneratorInterface $urls,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            LoginSuccessEvent::class => 'onLogin',
            // After the firewall (priority 8) has loaded the user
            KernelEvents::REQUEST     => ['onRequest', 6],
        ];
    }

    public function onLogin(LoginSuccessEvent $event): void
    {
        $user = $event->getUser();
        if (!$user instanceof StaffUser || !$event->getRequest()->hasSession()) {
            return;
        }
        $session = $event->getRequest()->getSession();
        if ($this->twoStep->isEnabled($user->getUserIdentifier())) {
            $session->set(self::SESSION_KEY, self::VERIFY);
        } else {
            $session->remove(self::SESSION_KEY);
        }
    }

    public function onRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }
        $request = $event->getRequest();
        // Only staff pages: never touch the session of a portal customer (reading it
        // would start one, or change the caching of their pages)
        if (!$request->hasPreviousSession() || 1 === preg_match(self::CUSTOMER_PATHS, $request->getPathInfo())) {
            return;
        }
        $route = (string) $request->attributes->get('_route');
        if ('' === $route || str_starts_with($route, '_wdt') || str_starts_with($route, '_profiler') || in_array($route, self::ALWAYS, true)) {
            return;
        }
        $pending = $request->getSession()->get(self::SESSION_KEY) === self::VERIFY;
        if ($pending) {
            if (!in_array($route, self::VERIFY_ROUTES, true)) {
                $event->setResponse($this->redirect($request->isXmlHttpRequest(), 'grase_two_step_verify'));
            }

            return;
        }
        if (in_array($route, self::VERIFY_ROUTES, true) || in_array($route, self::SETUP_ROUTES, true)) {
            return;
        }
        $user = $this->security->getUser();
        if ($user instanceof StaffUser && $this->twoStep->isRequired() && !$this->twoStep->isEnabled($user->getUserIdentifier())) {
            $event->setResponse($this->redirect($request->isXmlHttpRequest(), 'grase_account_two_step'));
        }
    }

    private function redirect(bool $xhr, string $route): RedirectResponse|JsonResponse
    {
        $url = $this->urls->generate($route);

        return $xhr ? new JsonResponse(['error' => 'two_step', 'location' => $url], 401) : new RedirectResponse($url);
    }
}
