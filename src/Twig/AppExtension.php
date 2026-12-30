<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Twig;

use App\Entity\Space;
use App\Stage\Plan;
use League\CommonMark\GithubFlavoredMarkdownConverter;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerInterface;
use Twig\Attribute\AsTwigFilter;
use Twig\Attribute\AsTwigFunction;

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

    /** The stage of a space from above with its bars, or nothing where nobody measured anything. */
    #[AsTwigFunction('stage_plan')]
    public function stagePlan(Space $space): ?Plan
    {
        return Plan::of(null === $space->getStageWidth() ? null : (float) $space->getStageWidth(), null === $space->getStageDepth() ? null : (float) $space->getStageDepth(), $space->getBars());
    }

    #[AsTwigFilter('remarks', isSafe: ['html'])]
    public function remarks(?string $text): string
    {
        return $this->sanitizer->sanitize($this->markdown->convert($text ?? '')->getContent());
    }

    /**
     * "1–3, 7" for 1, 2, 3 and 7.
     *
     * @param list<int> $numbers in order
     */
    #[AsTwigFilter('ranges')]
    public function ranges(array $numbers): string
    {
        $ranges = [];
        foreach ($numbers as $number) {
            $last = array_key_last($ranges);
            if (null !== $last && $ranges[$last][1] === $number - 1) {
                $ranges[$last][1] = $number;
            } else {
                $ranges[] = [$number, $number];
            }
        }

        return implode(', ', array_map(static fn (array $range): string => match ($range[1] - $range[0]) {
            0 => (string) $range[0],
            1 => $range[0].', '.$range[1],
            default => $range[0].'–'.$range[1],
        }, $ranges));
    }

    /** The number to dial, from one written for people: only digits and a plus in front, and of several the first. */
    #[AsTwigFilter('tel')]
    public function tel(string $phone): string
    {
        $first = (string) preg_replace('~[,;].*| / .*~s', '', str_replace('(0)', '', $phone));

        return (str_starts_with(trim($first), '+') ? '+' : '').preg_replace('/\D/', '', $first);
    }

    #[AsTwigFilter('web_host')]
    public function webHost(string $url): string
    {
        $host = parse_url($url, \PHP_URL_HOST);

        return \is_string($host) ? $host : '';
    }

    /** "1,5 kB" in Slovenian and "1.5 kB" in English: a request sets the language for the whole of PHP. */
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

        $number = new \NumberFormatter(\Locale::getDefault(), \NumberFormatter::DECIMAL);
        $number->setAttribute(\NumberFormatter::FRACTION_DIGITS, $unit > 0 && $size < 10 ? 1 : 0);

        return $number->format($size).' '.$units[$unit];
    }
}
