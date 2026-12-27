<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Form;

use App\Patch\VenueFileReader;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\NotNull;
use Symfony\Component\Validator\Constraints\Regex;

/** @extends AbstractType<array{base: int|string|null, file: ?\Symfony\Component\HttpFoundation\File\UploadedFile, note: ?string}> */
final class PatchRevisionType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            // The revision that was on the page when the form was opened.
            ->add('base', HiddenType::class, ['constraints' => [new NotBlank(), new Regex('/^[1-9]\d{0,8}$/D')]])
            ->add('file', FileType::class, [
                'label' => 'patch.new_file',
                'help' => 'patch.file_help',
                'attr' => ['accept' => '.'.VenueFileReader::EXTENSION],
                'constraints' => [new NotNull(message: 'attachment.file_missing')],
            ])
            ->add('note', TextType::class, ['label' => 'attachment.note', 'help' => 'patch.note_help', 'required' => false, 'constraints' => [new Length(max: 2000)]]);
    }
}
