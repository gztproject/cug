<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Form;

use App\Entity\Show;
use App\Incoming\EventReview;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * An event from a shared calendar, before it becomes a performance.
 *
 * @extends AbstractType<EventReview>
 */
final class EventReviewType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        // What has a performance already has its show too.
        if (true === $options['choose_show']) {
            $builder
                ->add('show', ChoiceType::class, [
                    'label' => 'incoming.show',
                    'required' => false,
                    'placeholder' => 'incoming.show_new',
                    'choices' => $options['shows'],
                    'choice_value' => static fn (?Show $show): string => $show?->getId()->toRfc4122() ?? '',
                    'choice_label' => static fn (Show $show): string => $show->getTitle(),
                    'choice_translation_domain' => false,
                ])
                ->add('newShow', TextType::class, ['label' => 'incoming.new_show', 'help' => 'incoming.new_show_help', 'required' => false]);
        }
        if (true === $options['one_off']) {
            $builder->add('oneOff', CheckboxType::class, ['label' => 'incoming.one_off', 'help' => 'incoming.one_off_help', 'required' => false]);
        }
        $builder
            ->add('space', SpaceChoiceType::class, ['choices' => $options['spaces'], 'required' => false])
            ->add('newVenue', TextType::class, ['label' => 'incoming.new_venue', 'help' => 'incoming.new_venue_help', 'required' => false])
            ->add('newVenueCity', TextType::class, ['label' => 'incoming.new_venue_city', 'required' => false])
            ->add('once', CheckboxType::class, ['label' => 'incoming.once', 'help' => 'incoming.once_help', 'required' => false])
            ->add('startsOn', DayType::class, ['label' => 'performance.starts_on'])
            ->add('endsOn', DayType::class, ['label' => 'performance.ends_on', 'help' => 'performance.ends_on_help', 'required' => false])
            ->add('callTime', TimeOfDayType::class, ['label' => 'performance.call_time', 'required' => false])
            ->add('startTime', TimeOfDayType::class, ['label' => 'performance.start_time', 'required' => false])
            ->add('endTime', TimeOfDayType::class, ['label' => 'performance.end_time', 'help' => 'performance.end_time_help', 'required' => false])
            ->add('notes', TextareaType::class, ['label' => 'performance.notes', 'help' => 'form.markdown_help', 'required' => false]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => EventReview::class, 'shows' => [], 'choose_show' => true, 'one_off' => false]);
        $resolver->setRequired('spaces');
        $resolver->setAllowedTypes('spaces', 'array');
        $resolver->setAllowedTypes('shows', 'array');
        $resolver->setAllowedTypes('choose_show', 'bool');
        $resolver->setAllowedTypes('one_off', 'bool');
    }
}
