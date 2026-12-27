<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Form;

use App\Entity\Contact;
use App\Entity\Show;
use App\Entity\Venue;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\TelType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;

/** @extends AbstractType<Contact> */
final class ContactType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('name', TextType::class, ['label' => 'contact.name', 'empty_data' => '']);
        if (null !== $options['role_at']) {
            $place = $options['role_at'] instanceof Venue ? 'venue' : 'show';
            $builder->add('role', TextType::class, [
                'label' => 'contact.role_at_'.$place,
                'help' => 'contact.role_help_at_'.$place,
                'required' => false,
                'mapped' => false,
                'constraints' => [new Length(max: 120)],
            ]);
        }
        $builder
            ->add('organisation', TextType::class, ['label' => 'contact.organisation', 'required' => false])
            ->add('phone', TelType::class, ['label' => 'contact.phone', 'required' => false])
            ->add('email', EmailType::class, ['label' => 'contact.email', 'required' => false])
            ->add('remarks', TextareaType::class, ['label' => 'contact.remarks', 'required' => false])
            ->add('scope', ScopeType::class, ['record' => $builder->getData(), 'everyone_help' => 'contact.everyone_help']);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Contact::class, 'role_at' => null]);
        $resolver->setAllowedTypes('role_at', ['null', Venue::class, Show::class]);
    }
}
