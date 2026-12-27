<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Form;

use App\Entity\Scope;
use App\Entity\Venue;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Who keeps and sees the venues that an import adds. The choices for each venue are beside this form, not in it.
 *
 * @extends AbstractType<array{scope: Scope}>
 */
final class ImportKeeperType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('scope', ScopeType::class, ['record' => $options['record'], 'everyone_help' => 'venue.everyone_help']);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setRequired('record');
        $resolver->setAllowedTypes('record', Venue::class);
    }
}
