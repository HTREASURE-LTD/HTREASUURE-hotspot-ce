<?php

use Symfony\Component\Dotenv\Dotenv;

require dirname(__DIR__).'/vendor/autoload.php';

if (method_exists(Dotenv::class, 'bootEnv')) {
    (new Dotenv())->bootEnv(dirname(__DIR__).'/.env');
}

if ($_SERVER['APP_DEBUG']) {
    umask(0000);
}

// The admin pages show a "problems need attention" banner from the health
// checks. Tests must not depend on the services of the machine they run on
// (a CI runner has systemd but no hotspot services): no service is checked
// unless a test sets HealthChecks::$serviceStates itself.
\App\Health\HealthChecks::$serviceStates = [];
