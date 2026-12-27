<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Form;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints\File;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotNull;

/** @extends AbstractType<array{file: ?\Symfony\Component\HttpFoundation\File\UploadedFile, note: ?string}> */
final class RevisionType extends AbstractType
{
    public function __construct(
        #[Autowire(env: 'int:MAX_UPLOAD_MB')]
        private readonly int $maxUploadMb,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('file', FileType::class, [
                'label' => 'attachment.new_file',
                'help' => 'attachment.files_help',
                'help_translation_parameters' => ['size' => $this->maxUploadMb],
                'constraints' => [new NotNull(message: 'attachment.file_missing'), new File(maxSize: $this->maxUploadMb.'Mi')],
            ])
            ->add('note', TextType::class, ['label' => 'attachment.note', 'help' => 'attachment.note_help', 'required' => false, 'constraints' => [new Length(max: 2000)]]);
    }
}
