<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Form;

use App\Calendar\SiteTime;
use App\Entity\PatchRevision;
use App\Entity\Performance;
use App\Enum\PerformanceStatus;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Contracts\Translation\TranslatorInterface;

/** @extends AbstractType<Performance> */
final class PerformanceType extends AbstractType
{
    public function __construct(private readonly TranslatorInterface $translator, private readonly SiteTime $siteTime)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $performance = $builder->getData();
        \assert($performance instanceof Performance);
        $show = $performance->getShow();
        // What happens only once has no page of its show, so this is the place for those fields too.
        if ($show->isOneOff()) {
            $builder
                ->add('title', TextType::class, ['label' => 'event.title', 'help' => 'event.title_help', 'property_path' => 'show.title', 'empty_data' => '', 'constraints' => [new NotBlank(), new Length(max: 160)]])
                ->add('company', TextType::class, ['label' => 'event.company', 'property_path' => 'show.company', 'required' => false, 'constraints' => [new Length(max: 160)]])
                ->add('scope', ScopeType::class, ['record' => $show, 'property_path' => 'show.scope', 'everyone_help' => 'event.everyone_help']);
        }
        $builder
            // Either this or the two after it. The server says so, because a browser can't.
            ->add('space', SpaceChoiceType::class, ['help' => 'performance.space_help', 'choices' => $options['spaces'], 'required' => false])
            ->add('placeName', TextType::class, ['label' => 'performance.place_name', 'help' => 'performance.place_name_help', 'required' => false])
            ->add('placeAddress', TextType::class, ['label' => 'performance.place_address', 'help' => 'performance.place_address_help', 'required' => false, 'attr' => ['autocomplete' => 'off']])
            ->add('startsOn', DayType::class, ['label' => 'performance.starts_on'])
            ->add('endsOn', DayType::class, ['label' => 'performance.ends_on', 'help' => 'performance.ends_on_help', 'required' => false])
            ->add('status', EnumType::class, [
                'class' => PerformanceStatus::class,
                'label' => 'performance.status',
                'help' => 'performance.status_help',
                'choice_label' => static fn (PerformanceStatus $status): string => $status->label(),
                'expanded' => true,
                'attr' => ['class' => 'radios radios-inline'],
            ])
            ->add('notes', TextareaType::class, ['label' => 'performance.notes', 'help' => 'form.markdown_help', 'required' => false])
            ->add('problems', TextareaType::class, ['label' => 'performance.problems', 'help' => 'performance.problems_help', 'required' => false]);
        // Only a crew with a calendar has a use for times.
        if (true === $options['times']) {
            $builder
                ->add('callTime', TimeOfDayType::class, ['label' => 'performance.call_time', 'required' => false])
                ->add('startTime', TimeOfDayType::class, ['label' => 'performance.start_time', 'required' => false])
                ->add('endTime', TimeOfDayType::class, ['label' => 'performance.end_time', 'help' => 'performance.end_time_help', 'required' => false]);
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
                    $this->siteTime->dayOf($revision->getCreatedAt()),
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
