<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Form;

use App\Entity\Space;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Event\PreSubmitEvent;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Count;
use Symfony\Component\Validator\Constraints\Valid;

/** @extends AbstractType<Space> */
final class BarsType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('bars', CollectionType::class, [
                'label' => false,
                'entry_type' => BarType::class,
                'allow_add' => true,
                'allow_delete' => true,
                'by_reference' => false,
                'error_bubbling' => false,
                'constraints' => [new Valid(), new Count(max: Space::MOST_BARS, maxMessage: 'bar.too_many')],
            ])
            ->addEventListener(FormEvents::PRE_SUBMIT, self::dropEmptyRows(...));
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Space::class]);
    }

    /** The page always has a few empty rows at the end, so that it also works without JavaScript. */
    private static function dropEmptyRows(PreSubmitEvent $event): void
    {
        $data = $event->getData();
        if (\is_array($data) && \is_array($data['bars'] ?? null)) {
            $data['bars'] = array_values(array_filter($data['bars'], static fn (mixed $row): bool => \is_array($row) && array_any(
                array_diff_key($row, ['kind' => true]),
                static fn (mixed $value): bool => \is_string($value) && '' !== trim($value),
            )));
            $event->setData($data);
        }
    }
}
