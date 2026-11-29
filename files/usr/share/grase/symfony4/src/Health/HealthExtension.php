<?php

namespace App\Health;

use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * health_problems() for the admin layout's warning bar
 */
class HealthExtension extends AbstractExtension
{
    public function __construct(private readonly HealthChecks $checks)
    {
    }

    public function getFunctions(): array
    {
        return [new TwigFunction('health_problems', fn (): array => $this->checks->problems())];
    }
}
