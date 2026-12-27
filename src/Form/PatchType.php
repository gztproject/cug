<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Form;

use App\Entity\Patch;
use App\Entity\Space;
use App\Patch\VenueFileReader;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotNull;

/**
 * Details of a patch and, with "with_file", its first venue file.
 *
 * @extends AbstractType<Patch>
 */
final class PatchType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $patch = $builder->getData();
        \assert($patch instanceof Patch);
        $withFile = true === $options['with_file'];
        if ($withFile) {
            $builder->add('file', FileType::class, [
                'label' => 'patch.file',
                'help' => 'patch.file_help',
                'mapped' => false,
                'attr' => ['accept' => '.'.VenueFileReader::EXTENSION],
                'constraints' => [new NotNull(message: 'attachment.file_missing')],
            ]);
            if ($patch->getVenue()->hasSeveralSpaces()) {
                $builder->add('space', ChoiceType::class, [
                    'label' => 'patch.space',
                    'choices' => $patch->getVenue()->getActiveSpaces(),
                    'choice_value' => static fn (?Space $space): string => $space?->getId()->toRfc4122() ?? '',
                    'choice_label' => static fn (Space $space): string => $space->getName(),
                    'choice_translation_domain' => false,
                ]);
            }
        }
        $builder->add('name', TextType::class, [
            'label' => 'patch.name',
            'help' => $withFile ? 'patch.name_help' : null,
            'required' => !$withFile,
            'empty_data' => '',
        ]);
        if ($withFile) {
            $builder->add('note', TextType::class, ['label' => 'attachment.note', 'required' => false, 'mapped' => false, 'constraints' => [new Length(max: 2000)]]);
        }
        $builder->add('scope', ScopeType::class, ['record' => $patch, 'everyone_help' => 'patch.everyone_help']);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Patch::class,
            'with_file' => false,
            // A new patch can take its name from the file, so only the edit form insists on one.
            'validation_groups' => static fn (FormInterface $form): array => true === $form->getConfig()->getOption('with_file') ? ['Default'] : ['Default', 'details'],
        ]);
        $resolver->setAllowedTypes('with_file', 'bool');
    }
}
