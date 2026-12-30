<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Form;

use App\Enum\BarKind;
use App\Stage\Bar;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/** @extends AbstractType<Bar> */
final class BarType extends AbstractType
{
    /** More than any limit allows, for a number that doesn't fit into a whole one. */
    private const int TOO_MUCH = 2_000_000_000;

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            // Not required for the browser: the page ends with empty rows, and those are left out when it is saved.
            // A row with anything else in it still needs a name, and the server says so.
            ->add('name', TextType::class, ['label' => 'bar.name', 'required' => false, 'empty_data' => '', 'attr' => ['autocomplete' => 'off']])
            ->add('kind', EnumType::class, ['label' => 'bar.kind', 'class' => BarKind::class, 'choice_label' => static fn (BarKind $kind): string => $kind->label()]);
        // People measure in metres, and a venue file counts in millimetres.
        $metres = new CallbackTransformer(
            static fn (mixed $millimetres): ?float => \is_int($millimetres) ? $millimetres / 1000 : null,
            static fn (mixed $metres): ?int => match (true) {
                !is_numeric($metres) => null,
                abs((float) $metres) > 1_000_000 => $metres > 0 ? self::TOO_MUCH : -self::TOO_MUCH,
                default => (int) round((float) $metres * 1000),
            },
        );
        foreach (['distance', 'offset', 'length', 'height'] as $field) {
            $builder->add($field, NumberType::class, ['label' => 'bar.'.$field, 'required' => false, 'scale' => 2, 'html5' => true, 'attr' => ['step' => '0.01']]);
            $builder->get($field)->addModelTransformer($metres);
        }
        $builder->add('angle', IntegerType::class, ['label' => 'bar.angle', 'required' => false, 'attr' => ['min' => -90, 'max' => 90, 'step' => 1]]);
        $builder->add('load', IntegerType::class, ['label' => 'bar.load', 'required' => false, 'attr' => ['min' => 0, 'max' => Bar::MAX_LOAD]]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Bar::class, 'label' => false]);
    }
}
