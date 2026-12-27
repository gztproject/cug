<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Security\Core\Validator\Constraints\UserPassword;

/** @extends AbstractType<array{current?: string, new: string}> */
final class ChangePasswordType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        if (true === $options['ask_current']) {
            $builder->add('current', PasswordType::class, ['label' => 'account.password_current', 'constraints' => [new UserPassword()], 'attr' => ['autocomplete' => 'current-password']]);
        }
        $builder->add('new', RepeatedType::class, [
            'type' => PasswordType::class,
            'invalid_message' => 'password.mismatch',
            'first_options' => ['label' => 'account.password_new', 'help' => 'account.password_help', 'constraints' => PasswordRules::constraints(), 'attr' => ['autocomplete' => 'new-password']],
            'second_options' => ['label' => 'account.password_repeat', 'attr' => ['autocomplete' => 'new-password']],
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['ask_current' => true]);
        $resolver->setAllowedTypes('ask_current', 'bool');
    }
}
