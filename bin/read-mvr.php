<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

/*
 * Reads one MVR file and prints what is in it as JSON. App\Rig\RigReader starts this in a process
 * that is locked in: no network, nothing to write to, and no file but the ones named here. That is
 * why it uses neither the framework nor Composer.
 */

use App\Rig\Sealed\Refused;
use App\Rig\Sealed\SceneReader;

foreach (['Refused', 'Archive', 'Matrix', 'Model', 'SceneReader'] as $class) {
    require __DIR__.'/../src/Rig/Sealed/'.$class.'.php';
}

try {
    echo json_encode(SceneReader::read($argv[1] ?? ''), \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE);
} catch (Refused $refused) {
    echo json_encode(['refused' => $refused->getMessage()], \JSON_THROW_ON_ERROR);
}
