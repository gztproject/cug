<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Form;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Email;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * What somebody may change about themselves. Not the account itself, so that a mistake leaves it as it was.
 *
 * @extends AbstractType<array{name?: string, email?: string, locale: string}>
 */
final class ProfileType extends AbstractType
{
    /** @param list<string> $locales */
    public function __construct(
        #[Autowire('%kernel.enabled_locales%')]
        private readonly array $locales,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        // The identity provider sets these two at every sign-in.
        if (true === $options['identity']) {
            $builder
                ->add('name', TextType::class, ['label' => 'account.name', 'constraints' => [new NotBlank(), new Length(max: 120)], 'attr' => ['autocomplete' => 'name']])
                ->add('email', EmailType::class, ['label' => 'account.email', 'constraints' => [new NotBlank(), new Email(), new Length(max: 180)], 'attr' => ['autocomplete' => 'email']]);
            if (true === $options['ask_current']) {
                // Whoever finds a phone unlocked could otherwise make the account theirs with a new address.
                $builder->add('current', PasswordType::class, ['label' => 'account.password_current', 'help' => 'account.email_needs_password', 'mapped' => false, 'required' => false, 'attr' => ['autocomplete' => 'current-password']]);
            }
        }
        $builder->add('locale', ChoiceType::class, [
            'label' => 'account.language',
            // Each in its own language, so that it can be found by whoever can't read this one.
            'choices' => array_combine(array_map(static fn (string $locale): string => mb_convert_case(\Locale::getDisplayLanguage($locale, $locale), \MB_CASE_TITLE), $this->locales), $this->locales),
            'choice_translation_domain' => false,
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['identity' => true, 'ask_current' => true]);
        $resolver->setAllowedTypes('identity', 'bool');
        $resolver->setAllowedTypes('ask_current', 'bool');
    }
}
