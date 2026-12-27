<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Form;

use App\Entity\Show;
use App\Enum\ShowStatus;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/** @extends AbstractType<Show> */
final class ShowType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('title', TextType::class, ['label' => 'show.title', 'empty_data' => ''])
            ->add('company', TextType::class, ['label' => 'show.company', 'required' => false])
            ->add('status', EnumType::class, ['class' => ShowStatus::class, 'label' => 'show.status', 'choice_label' => static fn (ShowStatus $status): string => 'show.status_'.$status->value])
            ->add('description', TextareaType::class, ['label' => 'show.description', 'help' => 'show.description_help', 'required' => false])
            ->add('remarks', TextareaType::class, ['label' => 'show.remarks', 'help' => 'form.markdown_help', 'required' => false])
            ->add('scope', ScopeType::class, ['record' => $builder->getData(), 'everyone_help' => 'show.everyone_help']);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Show::class]);
    }
}
