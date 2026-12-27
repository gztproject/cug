<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Security;

/** What can be asked of the voters in App\Security\Voter. */
final class Permission
{
    public const VIEW = 'VIEW';
    public const EDIT = 'EDIT';
    /** Add contacts or files of one's own to a venue or show, also to one that another crew keeps. */
    public const CONTRIBUTE = 'CONTRIBUTE';
    /** Permanently, as opposed to archiving, which is an edit. */
    public const DELETE = 'DELETE';
    /** Look after a crew: its members, invitations and claims. */
    public const MANAGE = 'MANAGE';
    /** Say that a venue belongs to one's own crew. */
    public const CLAIM = 'CLAIM';
    /** Take back that a venue belongs to a crew. */
    public const RELEASE = 'RELEASE';
}
