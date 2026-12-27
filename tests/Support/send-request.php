<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

/*
 * Sends one request to the API from a process of its own, for tests of what happens at the same
 * moment. Reads a serialized request from standard input, writes the status and the answer.
 */

use App\Kernel;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;

require dirname(__DIR__, 2).'/vendor/autoload.php';

/** @var array{path: string, token: string, fields: array<string, string>, file: string, headers: array<string, string>} $input */
$input = json_decode((string) stream_get_contents(\STDIN), true, flags: \JSON_THROW_ON_ERROR);
$request = Request::create('http://localhost'.$input['path'], 'POST', $input['fields'], [], ['file' => new UploadedFile($input['file'], 'rig.u512venue', test: true)], [
    'HTTP_AUTHORIZATION' => 'Bearer '.$input['token'],
    ...$input['headers'],
]);
$response = new Kernel('test', false)->handle($request);
echo json_encode(['status' => $response->getStatusCode(), 'answer' => json_decode((string) $response->getContent(), true)], \JSON_THROW_ON_ERROR);
