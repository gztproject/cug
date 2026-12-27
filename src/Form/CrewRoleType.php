<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Form;

use App\Enum\CrewRole;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\OptionsResolver\OptionsResolver;

/** @extends AbstractType<CrewRole> */
final class CrewRoleType extends AbstractType
{
    public function getParent(): string
    {
        return EnumType::class;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'class' => CrewRole::class,
            'label' => 'crew.role',
            'help' => 'crew.role_help',
            'choice_label' => static fn (CrewRole $role): string => 'role.'.$role->value,
        ]);
    }
}
