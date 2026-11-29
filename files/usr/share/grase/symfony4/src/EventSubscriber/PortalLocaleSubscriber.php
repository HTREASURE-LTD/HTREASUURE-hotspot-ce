<?php

namespace App\EventSubscriber;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * The captive portal's language: chosen by the customer (?lang=, remembered in
 * a cookie for a year), else the phone's preferred language when we have it,
 * else English. Admin pages are not affected.
 */
class PortalLocaleSubscriber implements EventSubscriberInterface
{
    public const COOKIE = 'ht_lang';
    /** Shown in this order, each in its own language */
    public const LANGUAGES = ['en' => 'English', 'pcm' => 'Pidgin', 'yo' => 'Yorùbá', 'ha' => 'Hausa', 'ig' => 'Igbo'];

    public static function getSubscribedEvents(): array
    {
        return [
            // Before Symfony's LocaleListener (16) and LocaleAwareListener (15)
            KernelEvents::REQUEST  => [['onRequest', 20]],
            KernelEvents::RESPONSE => [['onResponse', 0]],
        ];
    }

    public static function isPortal(Request $request): bool
    {
        $path = $request->getPathInfo();

        return '/uam' === $path || str_starts_with($path, '/uam/') || '/blocked' === $path;
    }

    public static function chosen(Request $request): ?string
    {
        foreach ([$request->query->get('lang'), $request->cookies->get(self::COOKIE)] as $lang) {
            if (is_string($lang) && isset(self::LANGUAGES[$lang])) {
                return $lang;
            }
        }

        return null;
    }

    public function onRequest(RequestEvent $event): void
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest() || !self::isPortal($request)) {
            return;
        }
        $request->setLocale(self::chosen($request) ?? $request->getPreferredLanguage(array_keys(self::LANGUAGES)) ?? 'en');
    }

    public function onResponse(ResponseEvent $event): void
    {
        $request = $event->getRequest();
        $lang = $request->query->get('lang');
        if (!$event->isMainRequest() || !self::isPortal($request) || !is_string($lang) || !isset(self::LANGUAGES[$lang])
            || $request->cookies->get(self::COOKIE) === $lang) {
            return;
        }
        $event->getResponse()->headers->setCookie(
            Cookie::create(self::COOKIE, $lang, new \DateTimeImmutable('+1 year'), '/', null, $request->isSecure(), true, false, Cookie::SAMESITE_LAX)
        );
    }
}
