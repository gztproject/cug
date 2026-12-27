<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Form;

use App\Enum\SeatingSide;
use App\Seating\Section;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/** @extends AbstractType<Section> */
final class SeatingSectionType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        // These are short codes, not sentences.
        $plain = ['spellcheck' => 'false', 'autocapitalize' => 'off', 'autocomplete' => 'off'];
        $builder
            ->add('name', TextType::class, ['label' => 'seating.section_name', 'help' => 'seating.section_name_help', 'empty_data' => ''])
            ->add('side', EnumType::class, ['label' => 'seating.side', 'class' => SeatingSide::class, 'choice_label' => static fn (SeatingSide $side): string => $side->label()])
            ->add('rows', TextareaType::class, ['label' => 'seating.rows', 'help' => 'seating.rows_help', 'empty_data' => '', 'attr' => ['rows' => 6, 'placeholder' => '1-10: 1-12 | 13-24', ...$plain]])
            ->add('accessible', TextareaType::class, ['label' => 'seating.accessible', 'help' => 'seating.accessible_help', 'required' => false, 'empty_data' => '', 'attr' => ['rows' => 2, 'placeholder' => '1: 1-4', ...$plain]])
            ->add('restricted', TextareaType::class, ['label' => 'seating.restricted', 'help' => 'seating.restricted_help', 'required' => false, 'empty_data' => '', 'attr' => ['rows' => 2, 'placeholder' => '1-10: 1 24', ...$plain]]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Section::class, 'label' => false]);
    }
}
