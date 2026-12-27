<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Patch;
use App\Entity\PatchRevision;
use App\Entity\Venue;
use App\Form\PatchRevisionType;
use App\Form\PatchType;
use App\Patch\InvalidVenueFile;
use App\Patch\OutdatedRevision;
use App\Patch\PatchManager;
use App\Patch\VenueFileReader;
use App\Repository\PerformanceRepository;
use App\Security\Permission;
use App\Storage\FileStorage;
use App\Storage\StoredFileResponse;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Lighting patches: venue files of the Unbound 512 app, with their heads as a table. */
final class PatchController extends AppController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly PatchManager $manager,
        private readonly PerformanceRepository $performances,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('/venues/{id:venue}/patches/new', name: 'app_patch_new', requirements: ['id' => Requirement::UUID], methods: ['GET', 'POST'])]
    #[IsGranted(Permission::VIEW, subject: 'venue', statusCode: 404)]
    #[IsGranted(Permission::CONTRIBUTE, subject: 'venue')]
    public function new(Request $request, Venue $venue): Response
    {
        $patch = new Patch($venue->getActiveSpaces()[0] ?? throw $this->createNotFoundException(), $this->currentUser(), $this->defaultScope(everyone: false));
        $form = $this->createForm(PatchType::class, $patch, ['with_file' => true])->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $file = $form->get('file')->getData();
            $note = $form->get('note')->getData();
            \assert($file instanceof UploadedFile);
            try {
                $content = $this->manager->inspect($file);
                $patch->setName(trim($patch->getName()) ?: $content->name ?? $this->translator->trans('patch.default_name'));
                $this->manager->create($patch, $file, $content, \is_string($note) ? $note : null);
                $this->addFlash('success', 'patch.published');

                return $this->redirectToRoute('app_patch_show', ['id' => $patch->getId()], Response::HTTP_SEE_OTHER);
            } catch (InvalidVenueFile $problem) {
                $this->explain($form, $problem);
            }
        }

        return $this->render('patch/new.html.twig', ['form' => $form, 'venue' => $venue]);
    }

    #[Route('/patches/{id:patch}', name: 'app_patch_show', requirements: ['id' => Requirement::UUID], methods: ['GET', 'POST'])]
    #[IsGranted(Permission::VIEW, subject: 'patch', statusCode: 404)]
    public function show(Request $request, Patch $patch): Response
    {
        $form = null;
        $status = null;
        $revision = $patch->getLatestRevision();
        if ($this->isGranted(Permission::EDIT, $patch) && !$patch->isArchived()) {
            $form = $this->createForm(PatchRevisionType::class, ['base' => $revision->getNumber()])->handleRequest($request);
            if ($form->isSubmitted() && $form->isValid()) {
                $file = $form->get('file')->getData();
                $note = $form->get('note')->getData();
                $base = $form->get('base')->getData();
                \assert($file instanceof UploadedFile && is_numeric($base));
                try {
                    $published = $this->manager->publish($patch, $file, $this->manager->inspect($file), (int) $base, \is_string($note) ? $note : null);
                    $this->addFlash('success', $published->getNumber() > $revision->getNumber() ? 'patch.revision_published' : 'patch.revision_same');

                    return $this->redirectToRoute('app_patch_show', ['id' => $patch->getId()], Response::HTTP_SEE_OTHER);
                } catch (InvalidVenueFile $problem) {
                    $this->explain($form, $problem);
                } catch (OutdatedRevision $outdated) {
                    // Starts over from the newer one, which the page now shows above the form.
                    $revision = $outdated->newest;
                    $form = $this->createForm(PatchRevisionType::class, ['base' => $revision->getNumber(), 'note' => $note]);
                    $form->addError(new FormError($this->translator->trans('patch.outdated', [
                        'number' => $revision->getNumber(),
                        'name' => $revision->getCreatedBy()?->getName() ?? $this->translator->trans('record.somebody'),
                    ])));
                    $status = Response::HTTP_CONFLICT;
                }
            }
        } elseif ($request->isMethod('POST')) {
            throw $this->createAccessDeniedException();
        }

        return $this->page($patch, $revision, $form, $status);
    }

    #[Route('/patches/{id:patch}/revisions/{number}', name: 'app_patch_revision', requirements: ['id' => Requirement::UUID, 'number' => '[1-9]\d{0,8}'], methods: ['GET'])]
    #[IsGranted(Permission::VIEW, subject: 'patch', statusCode: 404)]
    public function revision(Patch $patch, int $number): Response
    {
        return $this->page($patch, $this->find($patch, $number));
    }

    #[Route('/patches/{id:patch}/revisions/{number}/file', name: 'app_patch_file', requirements: ['id' => Requirement::UUID, 'number' => '[1-9]\d{0,8}'], methods: ['GET'])]
    #[IsGranted(Permission::VIEW, subject: 'patch', statusCode: 404)]
    public function download(Request $request, Patch $patch, int $number, FileStorage $storage): Response
    {
        $revision = $this->find($patch, $number);

        return StoredFileResponse::make($request, $storage->path($revision->getStorageKey()), 'application/octet-stream', $patch->getName().'.'.VenueFileReader::EXTENSION, $revision->getSha256());
    }

    #[Route('/patches/{id:patch}/edit', name: 'app_patch_edit', requirements: ['id' => Requirement::UUID], methods: ['GET', 'POST'])]
    #[IsGranted(Permission::EDIT, subject: 'patch')]
    public function edit(Request $request, Patch $patch): Response
    {
        $form = $this->createForm(PatchType::class, $patch)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->flush();
            $this->addFlash('success', 'flash.saved');

            return $this->redirectToRoute('app_patch_show', ['id' => $patch->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('patch/edit.html.twig', ['form' => $form, 'patch' => $patch]);
    }

    /** @param ?FormInterface<*> $form */
    private function page(Patch $patch, PatchRevision $revision, ?FormInterface $form = null, ?int $status = null): Response
    {
        return $this->render('patch/show.html.twig', [
            'patch' => $patch,
            'revision' => $revision,
            'content' => $this->manager->read($revision),
            'performances' => $this->performances->findUsing($patch, $this->currentUser()),
            'form' => $form,
        ], null === $status ? null : new Response(status: $status));
    }

    private function find(Patch $patch, int $number): PatchRevision
    {
        return $this->entityManager->getRepository(PatchRevision::class)->findOneBy(['patch' => $patch, 'number' => $number]) ?? throw $this->createNotFoundException();
    }

    /** @param FormInterface<*> $form */
    private function explain(FormInterface $form, InvalidVenueFile $problem): void
    {
        $form->get('file')->addError(new FormError($this->translator->trans($problem->reason, $problem->parameters)));
    }
}
