<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

require dirname(__DIR__).'/vendor/autoload.php';

if ($_SERVER['APP_DEBUG'] ?? false) {
    umask(0000);
}
