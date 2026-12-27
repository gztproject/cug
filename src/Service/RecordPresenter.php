<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Service;

use App\Entity\Attachment;
use App\Entity\Contact;
use App\Entity\EquipmentItem;
use App\Entity\Patch;
use App\Entity\Performance;
use App\Entity\Show;
use App\Entity\Space;
use App\Entity\Venue;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Attribute\AsTwigFilter;
use Twig\Attribute\AsTwigFunction;

/** What a record is called and which page it is on, the same for every kind. */
final readonly class RecordPresenter
{
    public function __construct(
        private UrlGeneratorInterface $urls,
        private TranslatorInterface $translator,
    ) {
    }

    #[AsTwigFunction('record_url')]
    public function url(Venue|Space|EquipmentItem|Contact|Attachment|Patch|Show|Performance $record, ?string $fragment = null): string
    {
        [$route, $page] = match (true) {
            $record instanceof Venue => ['app_venue_show', $record],
            $record instanceof Contact => ['app_contact_show', $record],
            $record instanceof Attachment => ['app_attachment_show', $record],
            $record instanceof Patch => ['app_patch_show', $record],
            $record instanceof Show => ['app_show_show', $record],
            $record instanceof Performance => ['app_performance_show', $record],
            default => ['app_venue_show', $record->getVenue()],
        };

        return $this->urls->generate($route, ['id' => $page->getId(), '_fragment' => $fragment]);
    }

    #[AsTwigFunction('record_name')]
    public function name(Venue|Space|EquipmentItem|Contact|Attachment|Patch|Show|Performance $record): string
    {
        return match (true) {
            $record instanceof EquipmentItem => $record->getFullName(),
            $record instanceof Attachment, $record instanceof Show => $record->getTitle(),
            $record instanceof Performance => \sprintf('%s, %s', $record->getShow()->getTitle(), $this->whereAndWhen($record)),
            default => $record->getName(),
        };
    }

    #[AsTwigFilter('where_and_when')]
    public function whereAndWhen(Performance $performance): string
    {
        return \sprintf('%s, %s', $performance->getVenue()->getName(), $this->dates($performance));
    }

    /** "zbor 14:00, začetek 19:30, konec 22:00", as far as it is known. */
    #[AsTwigFilter('times')]
    public function times(Performance $performance): string
    {
        $times = [];
        foreach (['call' => $performance->getCallTime(), 'start' => $performance->getStartTime(), 'end' => $performance->getEndTime()] as $what => $time) {
            if (null !== $time) {
                $times[] = $this->translator->trans('performance.at_'.$what, ['time' => (string) \IntlDateFormatter::formatObject($time, [\IntlDateFormatter::NONE, \IntlDateFormatter::SHORT], $this->translator->getLocale())]);
            }
        }

        return implode(', ', $times);
    }

    /** "12. mar. 2026", or "12. mar. – 14. mar. 2026" for several days. */
    #[AsTwigFilter('dates')]
    public function dates(Performance $performance): string
    {
        $start = $performance->getStartsOn();
        $end = $performance->getEndsOn();
        if (null === $start) {
            return '';
        }
        $locale = $this->translator->getLocale();
        $medium = [\IntlDateFormatter::MEDIUM, \IntlDateFormatter::NONE];
        if (null === $end || $end <= $start) {
            return (string) \IntlDateFormatter::formatObject($start, $medium, $locale);
        }
        $sameYear = $start->format('Y') === $end->format('Y');

        return \sprintf(
            '%s – %s',
            \IntlDateFormatter::formatObject($start, $sameYear ? new \IntlDatePatternGenerator($locale)->getBestPattern('MMMd') : $medium, $locale),
            \IntlDateFormatter::formatObject($end, $medium, $locale),
        );
    }
}
