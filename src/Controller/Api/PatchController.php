<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Controller\Api;

use App\Api\IdempotencyKeys;
use App\Api\Problem;
use App\Api\ScopeReader;
use App\Entity\Patch;
use App\Entity\PatchRevision;
use App\Entity\Space;
use App\Patch\InvalidVenueFile;
use App\Patch\OutdatedRevision;
use App\Patch\PatchManager;
use App\Patch\VenueFileReader;
use App\Security\Permission;
use App\Storage\FileStorage;
use App\Storage\StoredFileResponse;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

final class PatchController extends ApiController
{
    private const int MAX_NOTE = 2000;

    #[Route('/api/v1/patches/{id:patch}', name: 'api_patch', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    #[IsGranted(Permission::VIEW, subject: 'patch', statusCode: 404)]
    public function show(Patch $patch): JsonResponse
    {
        return $this->answer($this->presenter->patch($patch));
    }

    #[Route('/api/v1/patches/{id:patch}/revisions/{number}/file', name: 'api_patch_file', requirements: ['id' => Requirement::UUID, 'number' => '[1-9]\d{0,8}'], methods: ['GET'])]
    #[IsGranted(Permission::VIEW, subject: 'patch', statusCode: 404)]
    public function download(Request $request, Patch $patch, int $number, FileStorage $storage): Response
    {
        $revision = $this->entityManager->getRepository(PatchRevision::class)->findOneBy(['patch' => $patch, 'number' => $number]) ?? throw $this->createNotFoundException();

        return StoredFileResponse::make($request, $storage->path($revision->getStorageKey()), 'application/octet-stream', $patch->getName().'.'.VenueFileReader::EXTENSION, $revision->getSha256());
    }

    #[Route('/api/v1/spaces/{id:space}/patches', name: 'api_patch_create', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
    #[IsGranted(Permission::VIEW, subject: 'space', statusCode: 404)]
    #[IsGranted(Permission::CONTRIBUTE, subject: 'space')]
    public function create(Request $request, Space $space, PatchManager $manager, IdempotencyKeys $keys, ScopeReader $scopes, ValidatorInterface $validator, TranslatorInterface $translator): JsonResponse
    {
        $this->refuseIfArchived($space->isArchived() || $space->getVenue()->isArchived());
        $user = $this->currentUser();
        $file = $this->upload($request, $translator);
        $note = $this->note($request, $translator);
        [$id, $new] = $keys->once($request, $user, function () use ($request, $space, $user, $file, $note, $manager, $scopes, $validator, $translator): Uuid {
            $patch = new Patch($space, $user, $scopes->read($request->request, $user, $this->defaultScope(everyone: false)));
            try {
                $content = $manager->inspect($file);
                $patch->setName(trim($request->request->getString('name')) ?: $content->name ?? $translator->trans('patch.default_name'));
                $this->refuseUnlessValid($validator->validate($patch));

                return $manager->create($patch, $file, $content, $note)->getPatch()->getId();
            } catch (InvalidVenueFile $problem) {
                throw $this->refuse($problem);
            }
        });

        return $this->published($id, $new);
    }

    #[Route('/api/v1/patches/{id:patch}/revisions', name: 'api_patch_publish', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
    #[IsGranted(Permission::VIEW, subject: 'patch', statusCode: 404)]
    #[IsGranted(Permission::EDIT, subject: 'patch')]
    public function publish(Request $request, Patch $patch, PatchManager $manager, IdempotencyKeys $keys, TranslatorInterface $translator): JsonResponse
    {
        $this->refuseIfArchived($patch->isArchived());
        $file = $this->upload($request, $translator);
        $note = $this->note($request, $translator);
        $base = $request->request->getString('base_revision');
        if (1 !== preg_match('/^[1-9]\d{0,8}$/D', $base)) {
            throw Problem::invalid([['field' => 'base_revision', 'detail' => $translator->trans('api.base_missing')]]);
        }

        $before = $patch->getLatestRevision()->getNumber();
        [$id, $new] = $keys->once($request, $this->currentUser(), function () use ($patch, $file, $note, $base, $manager): Uuid {
            try {
                return $manager->publish($patch, $file, $manager->inspect($file), (int) $base, $note)->getId();
            } catch (InvalidVenueFile $problem) {
                throw $this->refuse($problem);
            } catch (OutdatedRevision $outdated) {
                throw new Problem(409, 'outdated-revision', 'api.outdated', ['number' => $outdated->newest->getNumber(), 'name' => $outdated->newest->getCreatedBy()?->getName() ?? ''], ['newest' => $this->presenter->revision($outdated->newest)]);
            }
        });
        $revision = $this->entityManager->find(PatchRevision::class, $id) ?? throw $this->createNotFoundException();

        return $this->answer($this->presenter->revision($revision), $new && $revision->getNumber() > $before ? Response::HTTP_CREATED : Response::HTTP_OK);
    }

    private function upload(Request $request, TranslatorInterface $translator): UploadedFile
    {
        $file = $request->files->all()['file'] ?? null;
        if (!$file instanceof UploadedFile || \UPLOAD_ERR_NO_FILE === $file->getError()) {
            throw Problem::invalid([['field' => 'file', 'detail' => $translator->trans('attachment.file_missing', domain: 'validators')]]);
        }
        if (!$file->isValid()) {
            // PHP turned it away: larger than the server takes, or it broke off on the way.
            throw \in_array($file->getError(), [\UPLOAD_ERR_INI_SIZE, \UPLOAD_ERR_FORM_SIZE], true) ? $this->refuse(new InvalidVenueFile('patch.refused.too_large', ['size' => intdiv(VenueFileReader::MAX_BYTES, 1024 * 1024)])) : new Problem(400, 'bad-request', 'api.upload_broken');
        }

        return $file;
    }

    private function note(Request $request, TranslatorInterface $translator): ?string
    {
        $note = trim($request->request->getString('note'));
        if (mb_strlen($note) > self::MAX_NOTE) {
            throw Problem::invalid([['field' => 'note', 'detail' => $translator->trans('api.note_too_long', ['limit' => self::MAX_NOTE])]]);
        }

        return '' === $note ? null : $note;
    }

    private function refuse(InvalidVenueFile $problem): Problem
    {
        return new Problem(422, 'invalid-venue-file', $problem->reason, $problem->parameters, ['reason' => substr($problem->reason, \strlen('patch.refused.'))]);
    }

    private function refuseIfArchived(bool $archived): void
    {
        if ($archived) {
            throw new Problem(403, 'archived', 'api.archived');
        }
    }

    private function published(Uuid $id, bool $new): JsonResponse
    {
        $patch = $this->entityManager->find(Patch::class, $id);
        if (null === $patch || !$this->isGranted(Permission::VIEW, $patch)) {
            throw $this->createNotFoundException();
        }
        // The one just made doesn't know its revision yet.
        $this->entityManager->refresh($patch);
        $answer = $this->answer($this->presenter->patch($patch), $new ? Response::HTTP_CREATED : Response::HTTP_OK);
        $answer->headers->set('Location', $this->generateUrl('api_patch', ['id' => $patch->getId()]));

        return $answer;
    }
}
