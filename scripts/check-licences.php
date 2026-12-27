<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

// Stops when a dependency has a licence that nobody has checked against the AGPL-3.0-or-later.
// Reads "composer licenses --format=json" from standard input.

// All of these may be combined with an AGPL-3.0-or-later work. A package that offers a choice needs only one of them.
const COMPATIBLE = ['MIT', 'BSD-2-Clause', 'BSD-3-Clause', 'ISC', 'Apache-2.0', 'LGPL-2.1-or-later', 'LGPL-3.0-or-later', 'GPL-3.0-or-later', 'AGPL-3.0-or-later'];

/** @var array{dependencies: array<string, array{version: string, license: list<string>}>} $report */
$report = json_decode((string) stream_get_contents(\STDIN), true, flags: \JSON_THROW_ON_ERROR);
$unknown = array_filter($report['dependencies'], static fn (array $package): bool => [] === array_intersect($package['license'], COMPATIBLE));
foreach ($unknown as $name => $package) {
    fwrite(\STDERR, sprintf("%s: %s\n", $name, implode(', ', $package['license']) ?: 'no licence given'));
}
if ([] !== $unknown) {
    exit(1);
}
printf("%d packages, all with a licence that is compatible with the AGPL.\n", count($report['dependencies']));
