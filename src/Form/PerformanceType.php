<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Form;

use App\Entity\Performance;
use App\Entity\Space;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/** @extends AbstractType<Performance> */
final class PerformanceType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('space', ChoiceType::class, [
                'label' => 'performance.space',
                'help' => 'performance.space_help',
                'placeholder' => 'performance.choose_space',
                'choices' => $options['spaces'],
                'choice_value' => static fn (?Space $space): string => $space?->getId()->toRfc4122() ?? '',
                'choice_label' => static fn (Space $space): string => implode(', ', array_filter([
                    $space->getVenue()->getName(),
                    $space->getVenue()->getCity(),
                    $space->getVenue()->hasSeveralSpaces() ? $space->getName() : null,
                ])),
                'choice_translation_domain' => false,
            ])
            ->add('startsOn', DateType::class, ['label' => 'performance.starts_on', 'input' => 'datetime_immutable'])
            ->add('endsOn', DateType::class, ['label' => 'performance.ends_on', 'help' => 'performance.ends_on_help', 'input' => 'datetime_immutable', 'required' => false])
            ->add('notes', TextareaType::class, ['label' => 'performance.notes', 'help' => 'form.markdown_help', 'required' => false])
            ->add('problems', TextareaType::class, ['label' => 'performance.problems', 'help' => 'performance.problems_help', 'required' => false]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Performance::class]);
        $resolver->setRequired('spaces');
        $resolver->setAllowedTypes('spaces', 'array');
    }
}
