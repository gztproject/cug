<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Form;

use App\Entity\User;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * A new account, only ever offered to somebody with an invitation.
 *
 * @extends AbstractType<User>
 */
final class RegistrationType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, ['label' => 'invitation.name', 'empty_data' => '', 'attr' => ['autocomplete' => 'name']])
            ->add('email', EmailType::class, ['label' => 'login.email', 'help' => 'invitation.email_help', 'empty_data' => '', 'attr' => ['autocomplete' => 'username']])
            ->add('password', PasswordType::class, [
                'label' => 'login.password',
                'help' => 'account.password_help',
                'mapped' => false,
                'constraints' => PasswordRules::constraints(),
                'attr' => ['autocomplete' => 'new-password'],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => User::class]);
    }
}
