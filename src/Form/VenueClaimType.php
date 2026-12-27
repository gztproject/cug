<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Form;

use App\Entity\Crew;
use App\Entity\VenueClaim;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/** @extends AbstractType<VenueClaim> */
final class VenueClaimType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('crew', ChoiceType::class, [
                'label' => 'claim.crew',
                'choices' => $options['crews'],
                'choice_value' => static fn (?Crew $crew): string => $crew?->getId()->toRfc4122() ?? '',
                'choice_label' => static fn (Crew $crew): string => $crew->getName(),
                'choice_translation_domain' => false,
            ])
            ->add('note', TextareaType::class, ['label' => 'claim.note', 'help' => 'claim.note_help', 'required' => false]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => VenueClaim::class]);
        $resolver->setRequired('crews');
        $resolver->setAllowedTypes('crews', 'array');
    }
}
