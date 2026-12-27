<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\Attachment;
use App\Security\Permission;
use App\Storage\FileStorage;
use App\Storage\StoredFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class AttachmentController extends ApiController
{
    #[Route('/api/v1/attachments/{id:attachment}/file', name: 'api_attachment_file', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    #[IsGranted(Permission::VIEW, subject: 'attachment', statusCode: 404)]
    public function download(Request $request, Attachment $attachment, FileStorage $storage): Response
    {
        $newest = $attachment->getLatestRevision();

        return StoredFileResponse::make($request, $storage->path($newest->getStorageKey()), 'application/octet-stream', $newest->getOriginalFilename(), $newest->getSha256());
    }
}
