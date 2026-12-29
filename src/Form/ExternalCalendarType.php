<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Form;

use App\Entity\Crew;
use App\Entity\ExternalCalendar;
use App\Entity\Show;
use App\Enum\CalendarKind;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * A calendar that somebody shares with the crew.
 *
 * @extends AbstractType<ExternalCalendar>
 */
final class ExternalCalendarType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $isNew = true === $options['is_new'];
        $builder
            // Never filled in again: it is a secret, and only its host is shown.
            ->add('address', TextType::class, [
                'label' => 'source.address',
                'help' => $isNew ? 'source.address_help' : 'source.address_keep',
                'mapped' => false,
                'required' => $isNew,
                'attr' => ['autocomplete' => 'off', 'inputmode' => 'url', 'spellcheck' => 'false'],
                'constraints' => $isNew ? [new NotBlank()] : [],
            ])
            ->add('kind', EnumType::class, [
                'label' => 'source.kind',
                'class' => CalendarKind::class,
                'expanded' => true,
                'attr' => ['class' => 'radios'],
                'choice_label' => static fn (CalendarKind $kind): string => 'source.kind_'.$kind->value,
            ])
            ->add('show', ChoiceType::class, [
                'label' => 'source.show',
                'help' => 'source.show_help',
                'required' => false,
                'placeholder' => 'source.show_new',
                'choices' => $options['shows'],
                'choice_value' => static fn (?Show $show): string => $show?->getId()->toRfc4122() ?? '',
                'choice_label' => static fn (Show $show): string => $show->getTitle(),
                'choice_translation_domain' => false,
            ])
            ->add('startsWithCall', ChoiceType::class, [
                'label' => 'source.begins_with',
                'expanded' => true,
                'attr' => ['class' => 'radios'],
                'choices' => ['source.begins_with_show' => false, 'source.begins_with_call' => true],
            ])
            ->add('name', TextType::class, [
                'label' => 'source.name',
                'help' => $isNew ? 'source.name_help' : null,
                'required' => !$isNew,
                'empty_data' => '',
                'constraints' => $isNew ? [] : [new NotBlank()],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => ExternalCalendar::class, 'is_new' => false]);
        $resolver->setRequired('shows');
        $resolver->setAllowedTypes('shows', 'array');
        $resolver->setAllowedTypes('is_new', 'bool');
    }
}
