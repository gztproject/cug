<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Scope;
use App\Entity\User;
use App\Enum\CrewRole;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

abstract class AppController extends AbstractController
{
    /** Token id for the one-button forms (archive, restore, checked, ...). */
    protected const ACTION_TOKEN = 'action';

    protected function currentUser(): User
    {
        $user = $this->getUser();

        return $user instanceof User ? $user : throw $this->createAccessDeniedException();
    }

    /** New records start with the user's first crew, or with the user when there is none they may edit. */
    protected function defaultScope(bool $everyone): Scope
    {
        $user = $this->currentUser();

        return new Scope($user->getCrews(CrewRole::Editor)[0] ?? null, $everyone && $user->mayShareWithEveryone());
    }

    /** assets/controllers/upload_controller.js sends files one by one and moves on when all have arrived. */
    protected function uploaded(Request $request, string $message, string $url): Response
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
    protected function refused(FormInterface $form): Response
    {
        $messages = [];
        foreach ($form->getErrors(deep: true) as $error) {
            $messages[] = $error->getMessage();
        }

        return $this->json(['error' => implode(' ', array_unique($messages))], Response::HTTP_UNPROCESSABLE_ENTITY);
    }
}
