<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Form;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Validator\Constraints\File;
use Symfony\Component\Validator\Constraints\NotNull;

/** @extends AbstractType<array{picture: ?UploadedFile}> */
final class AvatarType extends AbstractType
{
    /** More than any phone's photo. */
    private const int MOST_MB = 30;

    public function __construct(
        #[Autowire(env: 'int:MAX_UPLOAD_MB')]
        private readonly int $maxUploadMb,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('picture', FileType::class, [
            'label' => 'account.picture_file',
            'help' => 'account.picture_help',
            'attr' => ['accept' => 'image/*,.heic,.heif'],
            'constraints' => [new NotNull(message: 'attachment.file_missing'), new File(maxSize: min(self::MOST_MB, $this->maxUploadMb).'Mi')],
        ]);
    }
}
