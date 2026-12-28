<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Controller;

use App\AppRelease\Apk;
use App\AppRelease\AppReleases;
use App\Form\AppReleaseType;
use App\Repository\AppReleaseRepository;
use App\Security\AdminView;
use App\Storage\FileStorage;
use App\Storage\StoredFileResponse;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** What Unbound 512 is and where to get it, for as long as no store has it. */
final class UnboundController extends AppController
{
    public function __construct(private readonly AppReleaseRepository $releases)
    {
    }

    #[Route('/unbound512', name: 'app_unbound', methods: ['GET'])]
    public function about(): Response
    {
        return $this->render('unbound/show.html.twig', ['release' => $this->releases->findNewest()]);
    }

    /** Always the newest, so that a link that somebody passed on doesn't grow old. */
    #[Route('/unbound512/android', name: 'app_unbound_download', methods: ['GET'])]
    public function download(Request $request, FileStorage $storage): Response
    {
        $release = $this->releases->findNewest() ?? throw $this->createNotFoundException();

        return StoredFileResponse::make($request, $storage->path($release->getStorageKey()), 'application/vnd.android.package-archive', $release->getFilename(), $release->getSha256());
    }

    #[Route('/admin/unbound512', name: 'app_admin_unbound', methods: ['GET', 'POST'])]
    #[IsGranted(AdminView::ATTRIBUTE)]
    public function manage(Request $request, AppReleases $manager): Response
    {
        $form = $this->createForm(AppReleaseType::class)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $data = $form->getData();
            $file = $data['file'] ?? null;
            \assert(null !== $data && $file instanceof UploadedFile);
            $manager->add($data['version'] ?? (string) Apk::versionIn($file->getClientOriginalName()), $file, $data['note']);

            return $this->uploaded($request, 'unbound.added', $this->generateUrl('app_admin_unbound'));
        }
        if ($form->isSubmitted() && $request->isXmlHttpRequest()) {
            return $this->refused($form);
        }

        return $this->render('unbound/manage.html.twig', ['form' => $form, 'releases' => $this->releases->findNewestFirst()]);
    }

    #[Route('/admin/unbound512/{id}/delete', name: 'app_admin_unbound_delete', requirements: ['id' => Requirement::UUID], methods: ['GET', 'POST'])]
    #[IsGranted(AdminView::ATTRIBUTE)]
    public function delete(Request $request, string $id, AppReleases $manager): Response
    {
        $release = $this->releases->find($id) ?? throw $this->createNotFoundException();
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('delete', $request->request->getString('_token'))) {
                throw $this->createAccessDeniedException();
            }
            $manager->remove($release);
            $this->addFlash('success', 'flash.deleted');

            return $this->redirectToRoute('app_admin_unbound', status: Response::HTTP_SEE_OTHER);
        }

        return $this->render('record/delete.html.twig', [
            'type' => 'app_release',
            'name' => $release->getActivityLabel(),
            'type_name' => false,
            'mismatch' => false,
            'file_count' => 0,
            'patch_count' => 0,
            'performance_count' => 0,
            'back' => $this->generateUrl('app_admin_unbound'),
        ]);
    }
}
