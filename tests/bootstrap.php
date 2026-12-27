<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

use Symfony\Component\Filesystem\Filesystem;

require dirname(__DIR__).'/vendor/autoload.php';

// Files stored by earlier runs. The database is rolled back after each test, the files are not.
$data = dirname(__DIR__).'/var/test-data'.getenv('TEST_TOKEN');
new Filesystem()->remove($data);
new Filesystem()->mkdir([$data.'/files', $data.'/thumbnails', $data.'/uploads']);
