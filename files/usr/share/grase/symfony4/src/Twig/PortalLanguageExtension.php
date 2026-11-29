<?php

namespace App\Twig;

use App\EventSubscriber\PortalLocaleSubscriber;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * portal_languages(): the captive portal's languages for the picker
 */
class PortalLanguageExtension extends AbstractExtension
{
    public function getFunctions(): array
    {
        return [new TwigFunction('portal_languages', static fn (): array => PortalLocaleSubscriber::LANGUAGES)];
    }
}
