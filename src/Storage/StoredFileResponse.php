<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Storage;

use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\String\Slugger\AsciiSlugger;

/** Sends a stored file as it is. Whether the user may have it is checked before. */
final class StoredFileResponse
{
    public static function make(Request $request, string $path, string $contentType, string $filename, string $etag, string $disposition = HeaderUtils::DISPOSITION_ATTACHMENT): BinaryFileResponse
    {
        // PHP counts waiting for a slow connection as running time here.
        set_time_limit(0);
        $filename = trim((string) preg_replace('#[\p{C}/\\\\]+#u', ' ', $filename));
        $extension = pathinfo($filename, \PATHINFO_EXTENSION);
        $fallback = new AsciiSlugger()->slug(pathinfo($filename, \PATHINFO_FILENAME))->toString() ?: 'file';
        if (1 === preg_match('/^[A-Za-z0-9]{1,10}$/D', $extension)) {
            $fallback .= '.'.$extension;
        }
        $response = new BinaryFileResponse($path, headers: ['Content-Type' => $contentType, 'X-Content-Type-Options' => 'nosniff']);
        $response->headers->set('Content-Disposition', HeaderUtils::makeDisposition($disposition, $filename, $fallback));
        // The browser may keep it, but has to ask each time, so that signing out counts.
        $response->setPrivate()->setEtag($etag);
        $response->headers->addCacheControlDirective('no-cache');
        $response->isNotModified($request);

        return $response;
    }
}
