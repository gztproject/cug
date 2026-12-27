<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Form;

use App\Entity\Space;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/** @extends AbstractType<Space> */
final class SpaceType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        if (true === $options['with_name']) {
            $builder->add('name', TextType::class, ['label' => 'space.name', 'help' => 'space.name_help', 'empty_data' => '']);
        }
        foreach (['stageWidth' => 'space.stage_width', 'stageDepth' => 'space.stage_depth', 'stageHeight' => 'space.stage_height'] as $field => $label) {
            $builder->add($field, NumberType::class, [
                'label' => $label,
                'required' => false,
                'input' => 'string',
                'scale' => 2,
                'html5' => true,
                'attr' => ['step' => '0.01', 'min' => 0],
            ]);
        }
        $builder
            ->add('capacity', IntegerType::class, ['label' => 'space.capacity', 'required' => false, 'attr' => ['min' => 0]])
            ->add('power', TextareaType::class, ['label' => 'space.power', 'help' => 'space.power_help', 'required' => false])
            ->add('dmxPoints', TextareaType::class, ['label' => 'space.dmx_points', 'help' => 'space.dmx_points_help', 'required' => false])
            ->add('rigging', TextareaType::class, ['label' => 'space.rigging', 'help' => 'space.rigging_help', 'required' => false])
            ->add('remarks', TextareaType::class, ['label' => 'space.remarks', 'help' => 'form.markdown_help', 'required' => false]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Space::class, 'with_name' => true]);
        $resolver->setAllowedTypes('with_name', 'bool');
    }
}
