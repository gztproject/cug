<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Controller;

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
use App\Repository\PerformanceRepository;
use App\Security\Permission;
use App\Service\AttachmentManager;
use App\Service\RecordPresenter;
use App\Storage\FileStorage;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\String\Slugger\AsciiSlugger;

final class AttachmentController extends AppController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly AttachmentManager $manager,
        private readonly FileStorage $storage,
        private readonly PerformanceRepository $performances,
        private readonly RecordPresenter $presenter,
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

        return $this->render('attachment/show.html.twig', ['attachment' => $attachment, 'form' => $form]);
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

    #[Route('/files/{id}/{number}/{mode}', name: 'app_attachment_file', requirements: ['id' => Requirement::UUID, 'number' => '[1-9]\d{0,8}', 'mode' => 'download|view|thumbnail'], methods: ['GET'])]
    public function serve(Request $request, string $id, int $number, string $mode): Response
    {
        $revision = $this->entityManager->getRepository(AttachmentRevision::class)->findOneBy(['attachment' => $id, 'number' => $number]);
        if (null === $revision || !$this->isGranted(Permission::VIEW, $revision->getAttachment())) {
            throw $this->createNotFoundException();
        }

        if ('thumbnail' === $mode) {
            $path = $revision->isImage() ? $this->storage->thumbnailPath($revision->getStorageKey()) : null;

            return $this->sendFile($request, $path ?? throw $this->createNotFoundException(), 'image/webp', 'thumbnail.webp', HeaderUtils::DISPOSITION_INLINE, 't'.$revision->getSha256());
        }

        // Only what the server has verified is shown in the browser. All else, including SVG and HTML, is a download.
        $inline = 'view' === $mode && PreviewType::None !== $revision->getPreviewType();

        return $this->sendFile(
            $request,
            $this->storage->path($revision->getStorageKey()),
            $inline ? $revision->getMimeType() : 'application/octet-stream',
            $revision->getOriginalFilename(),
            $inline ? HeaderUtils::DISPOSITION_INLINE : HeaderUtils::DISPOSITION_ATTACHMENT,
            $revision->getSha256(),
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

    private function sendFile(Request $request, string $path, string $contentType, string $filename, string $disposition, string $etag): Response
    {
        // PHP counts waiting for a slow connection as running time here.
        set_time_limit(0);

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
