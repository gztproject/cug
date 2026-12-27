<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Enum;

enum AttachmentKind: string
{
    case Plan = 'plan';
    case ThreeD = '3d';
    case Photo = 'photo';
    case ShowFile = 'show_file';
    case Document = 'document';
    case Other = 'other';
}
