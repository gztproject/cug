<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Form;

use App\Equipment\EquipmentTable;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Validator\Constraints\File;
use Symfony\Component\Validator\Constraints\NotNull;

/** @extends AbstractType<array{file: ?UploadedFile}> */
final class EquipmentTableType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('file', FileType::class, [
            'label' => 'equipment.table_file',
            'attr' => ['accept' => '.csv,text/csv'],
            'constraints' => [new NotNull(message: 'attachment.file_missing'), new File(maxSize: EquipmentTable::MAX_BYTES)],
        ]);
    }
}
