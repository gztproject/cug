<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Form;

use App\Entity\PatchRevision;
use App\Entity\Performance;
use App\Entity\Space;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TimeType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Contracts\Translation\TranslatorInterface;

/** @extends AbstractType<Performance> */
final class PerformanceType extends AbstractType
{
    public function __construct(private readonly TranslatorInterface $translator)
    {
    }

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
        // Only a crew with a calendar has a use for times.
        if (true === $options['times']) {
            $time = ['input' => 'datetime_immutable', 'widget' => 'single_text', 'required' => false];
            $builder
                ->add('callTime', TimeType::class, ['label' => 'performance.call_time', ...$time])
                ->add('startTime', TimeType::class, ['label' => 'performance.start_time', ...$time])
                ->add('endTime', TimeType::class, ['label' => 'performance.end_time', 'help' => 'performance.end_time_help', ...$time]);
        }
        if ([] !== $options['patches']) {
            // After the space: moving somewhere else drops the patch that was there.
            $builder->add('patchRevision', ChoiceType::class, [
                'label' => 'performance.patch',
                'help' => 'performance.patch_help',
                'required' => false,
                'placeholder' => 'performance.patch_unknown',
                'choices' => $options['patches'],
                'choice_value' => static fn (?PatchRevision $revision): string => $revision?->getId()->toRfc4122() ?? '',
                'choice_label' => fn (PatchRevision $revision): string => \sprintf(
                    '%s, %s (%s)',
                    $revision->getPatch()->getName(),
                    $this->translator->trans('attachment.revision_n', ['number' => $revision->getNumber()]),
                    \IntlDateFormatter::formatObject($revision->getCreatedAt(), [\IntlDateFormatter::MEDIUM, \IntlDateFormatter::NONE], $this->translator->getLocale()),
                ),
                'choice_attr' => static fn (PatchRevision $revision): array => ['data-space' => $revision->getPatch()->getSpace()->getId()->toRfc4122()],
                'choice_translation_domain' => false,
                'group_by' => static fn (PatchRevision $revision): string => $revision->getPatch()->getVenue()->getName(),
            ]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Performance::class, 'patches' => [], 'times' => false]);
        $resolver->setRequired('spaces');
        $resolver->setAllowedTypes('spaces', 'array');
        $resolver->setAllowedTypes('patches', 'array');
        $resolver->setAllowedTypes('times', 'bool');
    }
}
