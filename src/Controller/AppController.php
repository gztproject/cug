<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Scope;
use App\Entity\User;
use App\Enum\CrewRole;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;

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
}
