<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Controller;

use App\Api\IdempotencyKeys;
use App\Api\Problem;
use App\Entity\Patch;
use App\Entity\PatchRevision;
use App\Entity\Venue;
use App\Form\PatchRevisionType;
use App\Form\PatchType;
use App\GdtfShare\GdtfShare;
use App\Patch\HeadChanges;
use App\Patch\HeadType;
use App\Patch\InvalidVenueFile;
use App\Patch\OutdatedRevision;
use App\Patch\PatchComparer;
use App\Patch\PatchHead;
use App\Patch\PatchManager;
use App\Patch\Plot;
use App\Patch\SimpleHead;
use App\Patch\VenueFileReader;
use App\Repository\PerformanceRepository;
use App\Security\Permission;
use App\Stage\Bar;
use App\Storage\FileStorage;
use App\Storage\StoredFileResponse;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Uid\Uuid;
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

    /** What differs between two versions: the newest and the one before it, unless others are asked for. */
    #[Route('/patches/{id:patch}/changes', name: 'app_patch_changes', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    #[IsGranted(Permission::VIEW, subject: 'patch', statusCode: 404)]
    public function changes(Patch $patch, PatchComparer $comparer, #[MapQueryParameter] ?int $from = null, #[MapQueryParameter] ?int $to = null): Response
    {
        $revisions = [];
        foreach ($patch->getRevisions() as $revision) {
            $revisions[$revision->getNumber()] = $revision;
        }
        krsort($revisions);
        $to ??= array_key_first($revisions);
        $from ??= max(1, $to - 1);
        $older = $revisions[$from] ?? throw $this->createNotFoundException();
        $newer = $revisions[$to] ?? throw $this->createNotFoundException();
        $before = $this->manager->read($older)->heads;
        $after = $this->manager->read($newer)->heads;

        return $this->render('patch/changes.html.twig', [
            'patch' => $patch,
            'revisions' => $revisions,
            'older' => $older,
            'newer' => $newer,
            // A file of a later version of the app is kept, but its heads can't be read here.
            'differences' => null === $before || null === $after ? null : $comparer->compare($before, $after),
        ]);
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

    /** The heads to change in the browser, see assets/controllers/heads_controller.js. */
    #[Route('/patches/{id:patch}/heads', name: 'app_patch_heads', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    #[IsGranted(Permission::VIEW, subject: 'patch', statusCode: 404)]
    #[IsGranted(Permission::EDIT, subject: 'patch')]
    public function heads(Patch $patch, GdtfShare $library): Response
    {
        $revision = $patch->getLatestRevision();
        $content = $this->manager->read($revision);
        if (null === $content->heads || $patch->isArchived()) {
            throw $this->createNotFoundException();
        }

        return $this->render('patch/heads.html.twig', [
            'patch' => $patch,
            'revision' => $revision,
            'heads' => array_map(static fn (PatchHead $head): array => [
                'at' => $head->position, 'type' => $head->typeIndex, 'name' => $head->name, 'universe' => $head->universe, 'address' => $head->address, 'number' => $head->number,
                'x' => $head->x, 'y' => $head->y, 'z' => $head->z, 'bar' => $head->bar,
            ], $content->heads),
            'plot_enabled' => $this->manager->canEditPlot,
            // What a head can be on, for choosing it by name and for knowing how far back and how high that is.
            'bars' => array_map(static fn (Bar $bar): array => [
                'name' => $bar->name, 'spot' => $bar->kind->isSpot(), 'flown' => $bar->kind->isFlown(), 'distance' => $bar->distance, 'offset' => $bar->offset, 'length' => $bar->length, 'angle' => $bar->turn() ?? 0, 'height' => $bar->height,
            ], $patch->getSpace()->getBars()),
            // The drawing on which heads are moved about.
            'plan' => $this->manager->canEditPlot ? Plot::plan($content, $patch->getSpace(), true) : null,
            // Of the file by their index, and then the simple ones by their name. An object, because Stimulus takes no list for it.
            'types' => (object) array_filter(array_map(static fn (?HeadType $type): ?array => null === $type ? null : ['label' => $type->label(), 'channels' => $type->channels], $content->types)),
            'library_enabled' => $library->enabled,
            'simple' => array_combine(array_column(SimpleHead::cases(), 'value'), array_map(static fn (SimpleHead $type): array => ['label' => $type->label(), 'channels' => \count($type->roles())], SimpleHead::cases())),
        ]);
    }

    /**
     * Publishes what was changed there, and says where it is. The browser sends the token as a
     * header, so that a request it repeats after a lost answer is the same one.
     */
    #[Route('/patches/{id:patch}/heads', name: 'app_patch_heads_publish', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
    #[IsGranted(Permission::VIEW, subject: 'patch', statusCode: 404)]
    #[IsGranted(Permission::EDIT, subject: 'patch')]
    #[IsCsrfTokenValid(self::ACTION_TOKEN, tokenKey: 'X-Token', tokenSource: IsCsrfTokenValid::SOURCE_HEADER)]
    public function publishHeads(Request $request, Patch $patch, IdempotencyKeys $keys): JsonResponse
    {
        if ($patch->isArchived()) {
            throw $this->createAccessDeniedException();
        }
        $note = mb_substr(trim($request->request->getString('note')), 0, 2000);
        $separate = null;
        if ($request->request->getBoolean('separate')) {
            $this->denyAccessUnlessGranted(Permission::CONTRIBUTE, $patch->getVenue());
            $separate = new Patch($patch->getSpace(), $this->currentUser(), $this->defaultScope(everyone: false));
            $separate->setName(mb_substr($patch->getName(), 0, 60).' ('.mb_substr($this->currentUser()->getName(), 0, 50).')');
        }
        try {
            $base = $this->find($patch, $request->request->getInt('base'));
            $changes = HeadChanges::fromJson($request->request->getString('changes'));
            [$id, $new] = $keys->once($request, $this->currentUser(), fn (): Uuid => $this->manager->edit($base, $changes, '' === $note ? null : $note, $separate)->getPatch()->getId());
        } catch (InvalidVenueFile $problem) {
            return $this->json(['message' => $this->translator->trans($problem->reason, $problem->parameters)], Response::HTTP_UNPROCESSABLE_ENTITY);
        } catch (Problem $problem) {
            return $this->json(['message' => $this->translator->trans($problem->detail, $problem->parameters)], $problem->getStatusCode());
        } catch (OutdatedRevision $outdated) {
            return $this->json(['newest' => $outdated->newest->getNumber(), 'message' => $this->translator->trans('patch.editor.outdated', [
                'number' => $outdated->newest->getNumber(),
                'name' => $outdated->newest->getCreatedBy()?->getName() ?? $this->translator->trans('record.somebody'),
            ])], Response::HTTP_CONFLICT);
        }
        if ($new) {
            $this->addFlash('success', null === $separate ? 'patch.revision_published' : 'patch.published');
        }

        return $this->json(['location' => $this->generateUrl('app_patch_show', ['id' => $id])], $new ? Response::HTTP_CREATED : Response::HTTP_OK);
    }

    /** @param ?FormInterface<*> $form */
    private function page(Patch $patch, PatchRevision $revision, ?FormInterface $form = null, ?int $status = null): Response
    {
        $content = $this->manager->read($revision);

        return $this->render('patch/show.html.twig', [
            'patch' => $patch,
            'revision' => $revision,
            'content' => $content,
            'plot' => Plot::of($content, $patch->getSpace()),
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
