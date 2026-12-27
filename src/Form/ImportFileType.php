<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Form;

use App\Exchange\ExchangeFormat;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Validator\Constraints\File;
use Symfony\Component\Validator\Constraints\NotNull;

/** @extends AbstractType<array{file: ?UploadedFile}> */
final class ImportFileType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('file', FileType::class, [
            'label' => 'import.file',
            'help' => 'import.file_help',
            'help_translation_parameters' => ['size' => intdiv(ExchangeFormat::MAX_BYTES, 1_000_000)],
            'attr' => ['accept' => '.json,application/json'],
            'constraints' => [new NotNull(message: 'attachment.file_missing'), new File(maxSize: ExchangeFormat::MAX_BYTES)],
        ]);
    }
}
