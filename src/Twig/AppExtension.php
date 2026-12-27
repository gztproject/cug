<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Twig;

use League\CommonMark\GithubFlavoredMarkdownConverter;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerInterface;
use Twig\Attribute\AsTwigFilter;

final readonly class AppExtension
{
    private GithubFlavoredMarkdownConverter $markdown;

    public function __construct(
        #[Target('app.remarks')]
        private HtmlSanitizerInterface $sanitizer,
    ) {
        $this->markdown = new GithubFlavoredMarkdownConverter([
            'html_input' => 'escape',
            'allow_unsafe_links' => false,
            'max_nesting_level' => 20,
            // People type remarks line by line and expect to see them that way.
            'renderer' => ['soft_break' => "<br>\n"],
        ]);
    }

    #[AsTwigFilter('remarks', isSafe: ['html'])]
    public function remarks(?string $text): string
    {
        return $this->sanitizer->sanitize($this->markdown->convert($text ?? '')->getContent());
    }

    #[AsTwigFilter('file_size')]
    public function fileSize(int $bytes): string
    {
        $units = ['B', 'kB', 'MB', 'GB'];
        $unit = 0;
        $size = (float) $bytes;
        while ($size >= 1000 && $unit < \count($units) - 1) {
            $size /= 1000;
            ++$unit;
        }

        return \sprintf($unit > 0 && $size < 10 ? '%.1f %s' : '%.0f %s', $size, $units[$unit]);
    }
}
