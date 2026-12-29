<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Form;

use App\Entity\Performance;
use App\Enum\PerformanceStatus;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Event\PreSubmitEvent;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Count;
use Symfony\Component\Validator\Constraints\Valid;

/**
 * Many dates of one show on one page. "usual" is only for filling the rows in the browser, see
 * assets/controllers/dates_controller.js: what gets saved is what the rows say.
 *
 * @extends AbstractType<array{rows: array<int, Performance>}>
 */
final class PerformanceBatchType extends AbstractType
{
    public const int MOST = 200;

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $row = ['show' => $options['show'], 'spaces' => $options['spaces'], 'times' => $options['times'], 'people' => $options['people']];
        $builder
            // Not a performance, so it mustn't be checked as one.
            ->add('usual', PerformanceRowType::class, [...$row, 'with_day' => false, 'mapped' => false])
            // A tour is often entered while its dates are still held and not agreed. One answer for all of them.
            ->add('status', EnumType::class, [
                'class' => PerformanceStatus::class,
                'label' => 'performance.status',
                'mapped' => false,
                'data' => PerformanceStatus::Confirmed,
                'choices' => [PerformanceStatus::Confirmed, PerformanceStatus::Option],
                'choice_label' => static fn (PerformanceStatus $status): string => $status->label(),
                'expanded' => true,
                'attr' => ['class' => 'radios radios-inline'],
            ])
            ->add('rows', CollectionType::class, [
                'label' => false,
                'entry_type' => PerformanceRowType::class,
                'entry_options' => $row,
                'allow_add' => true,
                'allow_delete' => true,
                'constraints' => [new Valid(), new Count(min: 1, max: self::MOST, minMessage: 'performance.no_dates', maxMessage: 'performance.too_many_dates')],
            ])
            ->addEventListener(FormEvents::PRE_SUBMIT, self::leaveOutEmptyRows(...));
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setRequired(['show', 'spaces', 'times', 'people']);
    }

    /** By what was typed, and not by what was understood: a row with nothing but a mistyped day must not vanish. */
    private static function leaveOutEmptyRows(PreSubmitEvent $event): void
    {
        $data = $event->getData();
        if (!\is_array($data) || !\is_array($data['rows'] ?? null)) {
            return;
        }
        $data['rows'] = array_filter($data['rows'], static fn (mixed $row): bool => \is_array($row)
            && array_any($row, static fn (mixed $value): bool => \is_string($value) ? '' !== trim($value) : [] !== $value));
        $event->setData($data);
    }
}
