<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Form;

use App\Calendar\DateFormat;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Exception\TransformationFailedException;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * A time of the day, written as 14:30. The browser's own field would ask for AM or PM in an English browser.
 *
 * @extends AbstractType<\DateTimeImmutable>
 */
final class TimeOfDayType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->addViewTransformer(new CallbackTransformer(
            static fn (?\DateTimeImmutable $time): string => $time?->format(DateFormat::TIME) ?? '',
            self::read(...),
        ));
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => null,
            // The number pad of a phone may have no colon, so 1430 is enough.
            'attr' => ['autocomplete' => 'off', 'placeholder' => 'form.time_placeholder', 'inputmode' => 'numeric'],
            'invalid_message' => 'form.time_invalid',
        ]);
    }

    public function getParent(): string
    {
        return TextType::class;
    }

    /** 14:30, 14.30, 1430 or only 14. */
    private static function read(?string $text): ?\DateTimeImmutable
    {
        if (null === $text || '' === trim($text)) {
            return null;
        }
        if (1 !== preg_match('/^\h*(?<hour>\d{1,2})(\h*[:.]?\h*(?<minute>\d\d))?\h*$/Du', $text, $found) || (int) $found['hour'] > 23 || (int) ($found['minute'] ?? 0) > 59) {
            throw new TransformationFailedException('Not a time of the day.');
        }

        return new \DateTimeImmutable(\sprintf('1970-01-01 %02d:%02d', $found['hour'], $found['minute'] ?? 0), new \DateTimeZone('UTC'));
    }
}
