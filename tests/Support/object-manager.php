<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

// Lets PHPStan check queries against the mapping.
use App\Kernel;

require __DIR__.'/../../vendor/autoload.php';

$kernel = new Kernel('dev', true);
$kernel->boot();

return $kernel->getContainer()->get('doctrine')->getManager();
