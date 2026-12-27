<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Security;

/** What can be asked of App\Security\Voter\RecordVoter. */
final class Permission
{
    public const VIEW = 'VIEW';
    public const EDIT = 'EDIT';
    /** Add contacts or files of one's own to a venue or show, also to one that another crew keeps. */
    public const CONTRIBUTE = 'CONTRIBUTE';
    /** Permanently, as opposed to archiving, which is an edit. */
    public const DELETE = 'DELETE';
}
