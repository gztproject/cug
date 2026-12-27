<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

$finder = new PhpCsFixer\Finder()
    ->in(__DIR__)
    ->exclude(['var', 'assets'])
    ->notPath(['config/bundles.php', 'config/reference.php', 'config/preload.php'])
    ->append([__FILE__, 'bin/console'])
;

return new PhpCsFixer\Config()
    ->setRiskyAllowed(true)
    ->setRules([
        '@Symfony' => true,
        '@Symfony:risky' => true,
        'declare_strict_types' => true,
    ])
    ->setFinder($finder)
;
