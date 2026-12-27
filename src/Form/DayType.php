<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Form;

use App\Calendar\DateFormat;
use App\Calendar\SiteTime;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Exception\TransformationFailedException;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * A day, written as 27. 12. 2026. The browser's own field would show it in the browser's language,
 * so that one only opens its calendar here, see assets/controllers/day_controller.js.
 *
 * @extends AbstractType<\DateTimeImmutable>
 */
final class DayType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->addViewTransformer(new CallbackTransformer(
            static fn (?\DateTimeImmutable $day): string => $day?->format(DateFormat::DAY) ?? '',
            self::read(...),
        ));
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => null,
            'attr' => ['autocomplete' => 'off', 'placeholder' => 'form.day_placeholder'],
            'invalid_message' => 'form.day_invalid',
        ]);
    }

    public function getParent(): string
    {
        return TextType::class;
    }

    /** With or without spaces, or as computers write it. Not with slashes: 3/4 is a day in March or in April, depending on whom you ask. */
    private static function read(?string $text): ?\DateTimeImmutable
    {
        if (null === $text || '' === trim($text)) {
            return null;
        }
        $isDay = preg_match('/^\h*(?<day>\d{1,2})\h*\.\h*(?<month>\d{1,2})\h*\.\h*(?<year>(19|20|21)\d\d)\h*\.?\h*$/Du', $text, $found)
            || preg_match('/^(?<year>(19|20|21)\d\d)-(?<month>\d\d)-(?<day>\d\d)$/D', $text, $found);
        if (!$isDay || !checkdate((int) $found['month'], (int) $found['day'], (int) $found['year'])) {
            throw new TransformationFailedException('Not a day.');
        }

        return SiteTime::day(\sprintf('%s-%02d-%02d', $found['year'], $found['month'], $found['day']));
    }
}
