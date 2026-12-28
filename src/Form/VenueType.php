<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Form;

use App\Entity\Venue;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CountryType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TelType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\UrlType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/** @extends AbstractType<Venue> */
final class VenueType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $venue = $builder->getData();
        \assert($venue instanceof Venue);
        $builder
            ->add('name', TextType::class, ['label' => 'venue.name', 'empty_data' => ''])
            ->add('address', TextType::class, ['label' => 'venue.address', 'help' => 'venue.address_help', 'required' => false])
            ->add('postalCode', TextType::class, ['label' => 'venue.postal_code', 'required' => false])
            ->add('city', TextType::class, ['label' => 'venue.city', 'required' => false])
            ->add('country', CountryType::class, ['label' => 'venue.country', 'required' => false, 'placeholder' => 'form.not_set', 'preferred_choices' => ['SI', 'HR', 'AT', 'IT']])
            ->add('latitude', NumberType::class, ['label' => 'venue.latitude', 'required' => false, 'scale' => 6, 'html5' => true, 'attr' => ['step' => 'any']])
            ->add('longitude', NumberType::class, ['label' => 'venue.longitude', 'required' => false, 'scale' => 6, 'html5' => true, 'attr' => ['step' => 'any']])
            ->add('website', UrlType::class, ['label' => 'venue.website', 'required' => false, 'default_protocol' => 'https'])
            ->add('phone', TelType::class, ['label' => 'venue.phone', 'help' => 'venue.phone_help', 'required' => false])
            ->add('email', EmailType::class, ['label' => 'venue.email', 'required' => false])
            ->add('access', TextareaType::class, ['label' => 'venue.access', 'help' => 'venue.access_help', 'required' => false])
            ->add('remarks', TextareaType::class, ['label' => 'venue.remarks', 'help' => 'form.markdown_help', 'required' => false]);
        // A venue with a confirmed owner stays theirs, and visible to everyone, until that is taken back.
        if (null === $venue->getOwningCrew()) {
            $builder->add('scope', ScopeType::class, ['record' => $venue, 'everyone_help' => 'venue.everyone_help']);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Venue::class]);
    }
}
