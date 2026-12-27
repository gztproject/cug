<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Enum;

/** How a stored file may be shown inside a page. Decided from its content, never from its name. */
enum PreviewType: string
{
    case None = 'none';
    case Image = 'image';
    case Pdf = 'pdf';
}
