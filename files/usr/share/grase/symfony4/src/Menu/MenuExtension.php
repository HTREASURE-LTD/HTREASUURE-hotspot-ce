<?php

namespace App\Menu;

use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Exposes main_menu() to Twig.
 */
class MenuExtension extends AbstractExtension
{
    public function __construct(private readonly MainMenu $mainMenu)
    {
    }

    public function getFunctions(): array
    {
        return [new TwigFunction('main_menu', fn (): MenuItem => $this->mainMenu->createMenu())];
    }
}
