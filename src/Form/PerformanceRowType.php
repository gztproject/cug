<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Form;

use App\Entity\Contact;
use App\Entity\Performance;
use App\Entity\Show;
use App\Entity\User;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\ChoiceList\ChoiceList;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * One performance among many, with what one knows when a list of dates comes. The rest can wait for its own page.
 *
 * @extends AbstractType<Performance>
 */
final class PerformanceRowType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        // Nothing is required here: rows that stay empty are left out, and the others are checked on the server.
        if (true === $options['with_day']) {
            $builder->add('startsOn', DayType::class, ['label' => 'performance.starts_on', 'required' => false]);
        }
        $builder
            ->add('space', SpaceChoiceType::class, ['choices' => $options['spaces'], 'required' => false])
            // Instead of it, for what isn't at a venue. The columns of the page have no heading for these two.
            ->add('placeName', TextType::class, ['label' => 'performance.place_name', 'required' => false, 'attr' => ['placeholder' => 'performance.place_name', 'autocomplete' => 'off']])
            ->add('placeAddress', TextType::class, ['label' => 'performance.place_address', 'required' => false, 'attr' => ['placeholder' => 'performance.place_address', 'autocomplete' => 'off']]);
        if (true === $options['times']) {
            $builder
                ->add('callTime', TimeOfDayType::class, ['label' => 'performance.call_time', 'required' => false])
                ->add('startTime', TimeOfDayType::class, ['label' => 'performance.start_time', 'required' => false])
                ->add('endTime', TimeOfDayType::class, ['label' => 'performance.end_time', 'required' => false]);
        }
        if ([] !== $options['people']) {
            $builder->add('people', ChoiceType::class, [
                'label' => 'calendar.people',
                'mapped' => false,
                'required' => false,
                'expanded' => true,
                'multiple' => true,
                'choices' => $options['people'],
                'choice_value' => ChoiceList::value($this, static fn (User|Contact|null $person): string => $person?->getId()->toRfc4122() ?? ''),
                'choice_label' => ChoiceList::label($this, static fn (User|Contact $person): string => $person->getName()),
                'choice_translation_domain' => false,
            ]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setRequired(['show', 'spaces', 'times', 'people']);
        $resolver->setDefaults([
            'data_class' => Performance::class,
            'empty_data' => static function (Options $options): \Closure {
                $show = $options['show'];
                \assert($show instanceof Show);

                return static fn (): Performance => new Performance($show);
            },
            'label' => false,
            'with_day' => true,
        ]);
        $resolver->setAllowedTypes('show', Show::class);
        $resolver->setAllowedTypes('spaces', 'array');
        $resolver->setAllowedTypes('times', 'bool');
        $resolver->setAllowedTypes('people', 'array');
        $resolver->setAllowedTypes('with_day', 'bool');
    }
}
