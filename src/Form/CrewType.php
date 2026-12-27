<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Form;

use App\Entity\Crew;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/** @extends AbstractType<Crew> */
final class CrewType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        // The short name stays with administrators of the site: OIDC_ROLE_MAP refers to it.
        $builder
            ->add('name', TextType::class, ['label' => 'crew.name', 'empty_data' => ''])
            ->add('calendarEnabled', CheckboxType::class, ['label' => 'calendar.enabled', 'help' => 'calendar.enabled_help', 'required' => false]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Crew::class]);
    }
}
