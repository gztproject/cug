<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Form;

use App\Entity\Space;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\ChoiceList\ChoiceList;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * A venue, or one of its spaces when it has several. One finds it by typing, see
 * assets/controllers/typeahead_controller.js; without JavaScript it is an ordinary list.
 *
 * @extends AbstractType<Space>
 */
final class SpaceChoiceType extends AbstractType
{
    public function configureOptions(OptionsResolver $resolver): void
    {
        // ChoiceList lets a page with many of these fields build the list only once.
        $resolver->setDefaults([
            'label' => 'performance.space',
            'placeholder' => 'performance.choose_space',
            'choice_value' => ChoiceList::value($this, static fn (?Space $space): string => $space?->getId()->toRfc4122() ?? ''),
            'choice_label' => ChoiceList::label($this, static fn (Space $space): string => implode(', ', array_filter([
                $space->getVenue()->getName(),
                $space->getVenue()->getCity(),
                $space->getVenue()->hasSeveralSpaces() ? $space->getName() : null,
            ]))),
            'choice_translation_domain' => false,
        ]);
        $resolver->setRequired('choices');
    }

    public function getParent(): string
    {
        return ChoiceType::class;
    }
}
