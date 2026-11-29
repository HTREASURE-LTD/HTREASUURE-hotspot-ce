<?php

namespace App;

use App\Util\OpeningHours;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;

class Kernel extends BaseKernel
{
    use MicroKernelTrait;

    public function boot(): void
    {
        // PHP's own default is UTC unless php.ini says otherwise; MariaDB and
        // FreeRADIUS use the system time zone. Use the system's here too, so
        // times written by PHP and dates compared in SQL agree ("paid today").
        date_default_timezone_set(OpeningHours::serverZone()->getName());
        parent::boot();
    }
}
