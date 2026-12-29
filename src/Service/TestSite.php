<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Whether this installation is only for trying things out, which every page then says.
 *
 * It is a setting of the server and not a row in the database: when data is copied from one
 * installation to the other, neither of them must start to say the wrong thing.
 */
final readonly class TestSite
{
    /** Where the real one is, if there is one. */
    public ?string $realUrl;
    /** Instead of the usual explanation, the same in every language. */
    public ?string $text;

    public function __construct(
        #[Autowire('%env(bool:TEST_SITE)%')]
        public bool $enabled,
        #[Autowire('%env(TEST_SITE_TEXT)%')]
        string $text,
        #[Autowire('%env(REAL_SITE_URL)%')]
        string $realUrl,
    ) {
        $this->text = '' === trim($text) ? null : trim($text);
        $this->realUrl = 1 === preg_match('~^https?://[^\s/]~i', trim($realUrl)) ? trim($realUrl) : null;
    }

    /** What the site is called on a phone and in a tab, so that nobody mixes the two up. */
    public function name(): string
    {
        return $this->enabled ? 'CUG test' : 'CUG';
    }
}
