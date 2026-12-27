<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Form;

use App\Entity\EquipmentItem;
use App\Entity\Space;
use App\Enum\EquipmentCondition;
use App\Enum\EquipmentKind;
use App\Repository\EquipmentItemRepository;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\NotNull;

/** @extends AbstractType<EquipmentItem> */
final class EquipmentItemType extends AbstractType
{
    public function __construct(private readonly EquipmentItemRepository $equipment)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $item = $builder->getData();
        \assert($item instanceof EquipmentItem);

        $builder
            ->add('kind', EnumType::class, [
                'class' => EquipmentKind::class,
                'label' => 'equipment.kind',
                'placeholder' => 'equipment.kind_placeholder',
                'choice_label' => static fn (EquipmentKind $kind): string => $kind->label(),
                'group_by' => static fn (EquipmentKind $kind): string => 'equipment.group_'.$kind->group()->value,
                // Only here: an imported item may come without one.
                'constraints' => [new NotNull(message: 'equipment.kind_missing')],
            ])
            ->add('category', TextType::class, ['label' => 'equipment.category', 'help' => 'equipment.category_help', 'required' => false, 'attr' => ['list' => 'equipment-categories']])
            ->add('quantity', IntegerType::class, ['label' => 'equipment.quantity', 'empty_data' => '1', 'attr' => ['min' => 0]])
            ->add('manufacturer', TextType::class, ['label' => 'equipment.manufacturer', 'required' => false])
            ->add('model', TextType::class, ['label' => 'equipment.model', 'empty_data' => '']);
        if ($item->getVenue()->hasSeveralSpaces()) {
            $builder->add('space', ChoiceType::class, [
                'label' => 'equipment.space',
                'required' => false,
                'placeholder' => 'space.whole_venue',
                'choices' => $item->getVenue()->getActiveSpaces(),
                'choice_value' => static fn (?Space $space): string => $space?->getId()->toRfc4122() ?? '',
                'choice_label' => static fn (Space $space): string => $space->getName(),
                'choice_translation_domain' => false,
            ]);
        }
        $builder
            ->add('location', TextType::class, ['label' => 'equipment.location', 'help' => 'equipment.location_help', 'required' => false])
            ->add('condition', EnumType::class, ['class' => EquipmentCondition::class, 'label' => 'equipment.condition', 'choice_label' => static fn (EquipmentCondition $condition): string => 'equipment.condition_'.$condition->value])
            ->add('remarks', TextareaType::class, ['label' => 'equipment.remarks', 'required' => false]);
    }

    public function finishView(FormView $view, FormInterface $form, array $options): void
    {
        $view->vars['categories'] = $this->equipment->findCategories();
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => EquipmentItem::class]);
    }
}
