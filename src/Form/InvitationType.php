<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Form;

use App\Entity\Crew;
use App\Entity\Invitation;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotNull;
use Symfony\Component\Validator\Constraints\Regex;

/** @extends AbstractType<Invitation> */
final class InvitationType extends AbstractType
{
    private const int NOTE_LENGTH = 600;

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $crews = $options['crews'];
        if (\is_array($crews) && [] !== $crews) {
            $builder->add('crew', ChoiceType::class, [
                'label' => 'admin.crew_column',
                'choices' => $crews,
                'choice_value' => static fn (?Crew $crew): string => $crew?->getId()->toRfc4122() ?? '',
                'choice_label' => static fn (Crew $crew): string => $crew->getName(),
                'choice_translation_domain' => false,
                'placeholder' => 1 === \count($crews) ? false : 'invitation.choose_crew',
                // An invitation always has a crew, so an empty answer can't go into it.
                'mapped' => false,
                'constraints' => [new NotNull()],
            ]);
        }

        $builder
            ->add('name', TextType::class, ['label' => 'invitation.person', 'help' => 'invitation.person_help', 'empty_data' => '', 'attr' => ['autocomplete' => 'off']])
            ->add('email', EmailType::class, ['label' => 'invitation.email', 'empty_data' => '', 'attr' => ['autocomplete' => 'off']])
            ->add('role', CrewRoleType::class)
            // Only for the letter, and not kept.
            ->add('note', TextareaType::class, [
                'label' => 'invitation.note',
                'help' => 'invitation.note_help',
                'mapped' => false,
                'required' => false,
                'attr' => ['rows' => 4, 'maxlength' => self::NOTE_LENGTH],
                'constraints' => [new Length(max: self::NOTE_LENGTH), new Regex(Invitation::WEB_ADDRESS, message: 'invitation.no_web_address', match: false)],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        // Empty when the crew is known already.
        $resolver->setDefaults(['data_class' => Invitation::class, 'crews' => []]);
        $resolver->setAllowedTypes('crews', Crew::class.'[]');
    }
}
