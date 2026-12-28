<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Controller;

use App\Cues\Cue;
use App\Cues\CueChecks;
use App\Cues\CuePresenter;
use App\Cues\InvalidShowFile;
use App\Cues\ShowComparer;
use App\Cues\ShowFile;
use App\Cues\ShowFileReader;
use App\Entity\Attachment;
use App\Entity\AttachmentRevision;
use App\Entity\Performance;
use App\Entity\Show;
use App\Entity\Space;
use App\Entity\Venue;
use App\Enum\AttachmentKind;
use App\Enum\PreviewType;
use App\Form\AttachmentType;
use App\Form\RevisionType;
use App\Repository\AttachmentRepository;
use App\Repository\PerformanceRepository;
use App\Rig\Rig;
use App\Rig\RigFiles;
use App\Rig\RigView;
use App\Security\Permission;
use App\Service\AttachmentManager;
use App\Service\RecordPresenter;
use App\Storage\FileStorage;
use App\Storage\StoredFileResponse;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class AttachmentController extends AppController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly AttachmentManager $manager,
        private readonly FileStorage $storage,
        private readonly PerformanceRepository $performances,
        private readonly AttachmentRepository $attachments,
        private readonly RecordPresenter $presenter,
        private readonly ShowFileReader $shows,
        private readonly CuePresenter $cues,
        private readonly ShowComparer $comparer,
        private readonly RigFiles $rigs,
    ) {
    }

    #[Route('/venues/{id:venue}/files/new', name: 'app_venue_attachment_new', requirements: ['id' => Requirement::UUID], methods: ['GET', 'POST'])]
    #[IsGranted(Permission::VIEW, subject: 'venue', statusCode: 404)]
    #[IsGranted(Permission::CONTRIBUTE, subject: 'venue')]
    public function newAtVenue(Request $request, Venue $venue, #[MapQueryParameter] AttachmentKind $kind = AttachmentKind::Plan): Response
    {
        return $this->newAt($request, $venue, $kind);
    }

    #[Route('/shows/{id:show}/files/new', name: 'app_show_attachment_new', requirements: ['id' => Requirement::UUID], methods: ['GET', 'POST'])]
    #[IsGranted(Permission::VIEW, subject: 'show', statusCode: 404)]
    #[IsGranted(Permission::CONTRIBUTE, subject: 'show')]
    public function newAtShow(Request $request, Show $show, #[MapQueryParameter] AttachmentKind $kind = AttachmentKind::ShowFile): Response
    {
        return $this->newAt($request, $show, $kind);
    }

    #[Route('/performances/{id:performance}/files/new', name: 'app_performance_attachment_new', requirements: ['id' => Requirement::UUID], methods: ['GET', 'POST'])]
    #[IsGranted(Permission::VIEW, subject: 'performance', statusCode: 404)]
    #[IsGranted(Permission::CONTRIBUTE, subject: 'performance')]
    public function newAtPerformance(Request $request, Performance $performance, #[MapQueryParameter] AttachmentKind $kind = AttachmentKind::ShowFile): Response
    {
        return $this->newAt($request, $performance, $kind);
    }

    #[Route('/files/{id:attachment}', name: 'app_attachment_show', requirements: ['id' => Requirement::UUID], methods: ['GET', 'POST'])]
    #[IsGranted(Permission::VIEW, subject: 'attachment', statusCode: 404)]
    public function show(Request $request, Attachment $attachment): Response
    {
        $form = null;
        if ($this->isGranted(Permission::EDIT, $attachment)) {
            $form = $this->createForm(RevisionType::class)->handleRequest($request);
            if ($form->isSubmitted() && $form->isValid()) {
                $file = $form->get('file')->getData();
                $note = $form->get('note')->getData();
                \assert($file instanceof UploadedFile);
                $this->manager->addRevision($attachment, $file, \is_string($note) ? $note : null);

                return $this->uploaded($request, 'attachment.revision_added', $this->generateUrl('app_attachment_show', ['id' => $attachment->getId()]));
            }
            if ($form->isSubmitted() && $request->isXmlHttpRequest()) {
                return $this->refused($form);
            }
        } elseif ($request->isMethod('POST')) {
            throw $this->createAccessDeniedException();
        }

        $show = $this->showIn($attachment->getLatestRevision());
        $rig = $this->rigs->open($attachment->getLatestRevision());

        return $this->render('attachment/show.html.twig', [
            'attachment' => $attachment,
            'form' => $form,
            'neighbours' => $this->neighbours($attachment),
            'show' => $show instanceof ShowFile ? $show : null,
            'show_refused' => \is_string($show) ? $show : null,
            'cues' => $show instanceof ShowFile ? array_map(fn (Cue $cue): array => ['cue' => $cue, 'type' => $this->cues->type($cue), 'facts' => $this->cues->facts($cue, $show)], $show->cues) : [],
            'warnings' => $show instanceof ShowFile ? CueChecks::of($show) : [],
            'rig' => $rig instanceof Rig ? $rig : null,
            'rig_refused' => \is_string($rig) ? $rig : null,
            'views' => $rig instanceof Rig ? array_filter(['above' => RigView::fromAbove($rig), 'front' => RigView::fromTheFront($rig)]) : [],
        ]);
    }

    #[Route('/files/{id:attachment}/changes', name: 'app_attachment_changes', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    #[IsGranted(Permission::VIEW, subject: 'attachment', statusCode: 404)]
    public function changes(Attachment $attachment, #[MapQueryParameter] ?int $from = null, #[MapQueryParameter] ?int $to = null): Response
    {
        $revisions = [];
        foreach ($attachment->getRevisions() as $revision) {
            $revisions[$revision->getNumber()] = $revision;
        }
        krsort($revisions);
        $to ??= array_key_first($revisions);
        $from ??= max(1, $to - 1);
        $older = $revisions[$from] ?? throw $this->createNotFoundException();
        $newer = $revisions[$to] ?? throw $this->createNotFoundException();
        $before = $this->showIn($older) ?? throw $this->createNotFoundException();
        $after = $this->showIn($newer) ?? throw $this->createNotFoundException();

        return $this->render('attachment/changes.html.twig', [
            'attachment' => $attachment,
            'revisions' => $revisions,
            'older' => $older,
            'newer' => $newer,
            'refused' => \is_string($before) ? $before : (\is_string($after) ? $after : null),
            'differences' => $before instanceof ShowFile && $after instanceof ShowFile ? $this->comparer->compare($before, $after) : [],
        ]);
    }

    #[Route('/files/{id:attachment}/edit', name: 'app_attachment_edit', requirements: ['id' => Requirement::UUID], methods: ['GET', 'POST'])]
    #[IsGranted(Permission::EDIT, subject: 'attachment')]
    public function edit(Request $request, Attachment $attachment): Response
    {
        $form = $this->createForm(AttachmentType::class, $attachment, ['targets' => $this->targetsFor($attachment)])->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->flush();
            $this->addFlash('success', 'flash.saved');

            return $this->redirectToRoute('app_attachment_show', ['id' => $attachment->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('attachment/edit.html.twig', ['form' => $form, 'attachment' => $attachment]);
    }

    #[Route('/files/{id}/{number}/{mode}', name: 'app_attachment_file', requirements: ['id' => Requirement::UUID, 'number' => '[1-9]\d{0,8}', 'mode' => 'download|view|large|thumbnail'], methods: ['GET'])]
    public function serve(Request $request, string $id, int $number, string $mode): Response
    {
        $revision = $this->entityManager->getRepository(AttachmentRevision::class)->findOneBy(['attachment' => $id, 'number' => $number]);
        if (null === $revision || !$this->isGranted(Permission::VIEW, $revision->getAttachment())) {
            throw $this->createNotFoundException();
        }

        if ('thumbnail' === $mode || 'large' === $mode) {
            $key = $revision->isImage() ? $revision->getStorageKey() : throw $this->createNotFoundException();
            $path = 'large' === $mode ? $this->storage->largePath($key) : $this->storage->thumbnailPath($key);

            return StoredFileResponse::make($request, $path ?? throw $this->createNotFoundException(), 'image/webp', $mode.'.webp', $mode[0].$revision->getSha256(), HeaderUtils::DISPOSITION_INLINE);
        }

        if ('view' === $mode && $revision->isHeif()) {
            $path = $this->storage->copyPath($revision->getStorageKey()) ?? throw $this->createNotFoundException();

            return StoredFileResponse::make($request, $path, 'image/jpeg', pathinfo($revision->getOriginalFilename(), \PATHINFO_FILENAME).'.jpg', 'v'.$revision->getSha256(), HeaderUtils::DISPOSITION_INLINE);
        }

        // Only what the server has verified is shown in the browser. All else, including SVG and HTML, is a download.
        $inline = 'view' === $mode && PreviewType::None !== $revision->getPreviewType();

        return StoredFileResponse::make(
            $request,
            $this->storage->path($revision->getStorageKey()),
            $inline ? $revision->getMimeType() : 'application/octet-stream',
            $revision->getOriginalFilename(),
            $revision->getSha256(),
            $inline ? HeaderUtils::DISPOSITION_INLINE : HeaderUtils::DISPOSITION_ATTACHMENT,
        );
    }

    private function newAt(Request $request, Venue|Show|Performance $place, AttachmentKind $kind): Response
    {
        $draft = new Attachment($place, $this->currentUser(), $this->defaultScope(everyone: false));
        $draft->setKind($kind);
        $form = $this->createForm(AttachmentType::class, $draft, ['with_files' => true, 'targets' => $this->targetsFor($draft)])->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            /** @var list<UploadedFile> $files */
            $files = $form->get('files')->getData();
            $title = $form->get('title')->getData();
            $note = $form->get('note')->getData();
            foreach ($files as $index => $file) {
                $attachment = new Attachment($draft->getTarget(), $this->currentUser(), $draft->getScope());
                $attachment->setKind($draft->getKind());
                $attachment->setTitle($this->title(\is_string($title) ? $title : '', $file, $index, \count($files)));
                $this->manager->create($attachment, $file, \is_string($note) ? $note : null);
            }

            return $this->uploaded($request, 'attachment.uploaded', $this->presenter->url($place, AttachmentKind::Photo === $draft->getKind() ? 'photos' : 'files'));
        }
        if ($form->isSubmitted() && $request->isXmlHttpRequest()) {
            return $this->refused($form);
        }

        return $this->render('attachment/upload.html.twig', ['form' => $form, 'place' => $place, 'kind' => $draft->getKind()]);
    }

    /** @return ShowFile|string|null a show of Linux Show Player, why it can't be read, or null for any other file */
    private function showIn(AttachmentRevision $revision): ShowFile|string|null
    {
        if (ShowFileReader::EXTENSION !== strtolower($revision->getExtension() ?? '')) {
            return null;
        }
        try {
            if ($revision->getSize() > ShowFileReader::MAX_BYTES) {
                throw new InvalidShowFile('cue.refused.too_large');
            }

            return $this->shows->read((string) file_get_contents($this->storage->path($revision->getStorageKey())));
        } catch (InvalidShowFile $refused) {
            return $refused->reason;
        }
    }

    /**
     * The photos before and after this one, in the order in which the page of the venue, show or performance has them.
     *
     * @return ?array{position: int, count: int, previous: ?Attachment, next: ?Attachment} null when there is nothing to go through
     */
    private function neighbours(Attachment $attachment): ?array
    {
        if (!$attachment->isPhoto() || $attachment->isArchived()) {
            return null;
        }
        $user = $this->currentUser();
        $target = $attachment->getTarget();
        $photos = array_values(array_filter(match (true) {
            $target instanceof Venue => $this->attachments->findAtVenue($target, $user),
            $target instanceof Space => $this->attachments->findAtVenue($target->getVenue(), $user),
            $target instanceof Show => $this->attachments->findOfShow($target, $this->performances->findOfShow($target, $user), $user),
            $target instanceof Performance => $this->attachments->findOfPerformance($target, $user),
        }, static fn (Attachment $other): bool => $other->isPhoto()));
        $index = array_search($attachment, $photos, true);

        return false === $index || 1 === \count($photos) ? null : [
            'position' => $index + 1,
            'count' => \count($photos),
            'previous' => $photos[$index - 1] ?? null,
            'next' => $photos[$index + 1] ?? null,
        ];
    }

    /** @return list<Venue|Space|Show|Performance> what the file could hang on instead */
    private function targetsFor(Attachment $attachment): array
    {
        $current = $attachment->getTarget();
        $home = $attachment->getHomes()[0];
        $targets = [$home, ...$home instanceof Show ? $this->performances->findOfShow($home, $this->currentUser()) : ($home->hasSeveralSpaces() ? $home->getActiveSpaces() : [])];

        // The one it has stays possible, also after it was archived.
        return \in_array($current, $targets, true) ? $targets : [...$targets, $current];
    }

    /** assets/controllers/upload_controller.js sends files one by one and moves on when all have arrived. */
    private function uploaded(Request $request, string $message, string $url): Response
    {
        if ($request->isXmlHttpRequest()) {
            return $this->json(['location' => $url], Response::HTTP_CREATED);
        }
        $this->addFlash('success', $message);

        return $this->redirect($url, Response::HTTP_SEE_OTHER);
    }

    /**
     * @template T
     *
     * @param FormInterface<T> $form
     */
    private function refused(FormInterface $form): Response
    {
        $messages = [];
        foreach ($form->getErrors(deep: true) as $error) {
            $messages[] = $error->getMessage();
        }

        return $this->json(['error' => implode(' ', array_unique($messages))], Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    private function title(string $title, UploadedFile $file, int $index, int $count): string
    {
        $title = trim($title);
        if ('' === $title) {
            $title = pathinfo($file->getClientOriginalName(), \PATHINFO_FILENAME) ?: 'file';
        } elseif ($count > 1) {
            $title .= ' '.($index + 1);
        }

        return mb_substr($title, 0, 200);
    }
}
