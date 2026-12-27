<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Form;

use App\Entity\SeatingPlan;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Event\PreSubmitEvent;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Count;
use Symfony\Component\Validator\Constraints\Valid;

/** @extends AbstractType<SeatingPlan> */
final class SeatingPlanType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, ['label' => 'seating.name', 'help' => 'seating.name_help', 'empty_data' => ''])
            ->add('sections', CollectionType::class, [
                'label' => false,
                'entry_type' => SeatingSectionType::class,
                'allow_add' => true,
                'allow_delete' => true,
                'by_reference' => false,
                'error_bubbling' => false,
                'constraints' => [new Valid(), new Count(min: 1, max: SeatingPlan::MOST_SECTIONS, minMessage: 'seating.no_sections', maxMessage: 'seating.too_many_sections')],
            ])
            ->add('remarks', TextareaType::class, ['label' => 'seating.remarks', 'help' => 'form.markdown_help', 'required' => false])
            ->addEventListener(FormEvents::PRE_SUBMIT, self::keepTheOrder(...));
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => SeatingPlan::class]);
    }

    /** The order on the page counts, whatever number a section had before it was moved. */
    private static function keepTheOrder(PreSubmitEvent $event): void
    {
        $data = $event->getData();
        if (\is_array($data) && \is_array($data['sections'] ?? null)) {
            $data['sections'] = array_values($data['sections']);
            $event->setData($data);
        }
    }
}
