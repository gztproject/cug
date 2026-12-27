<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Form;

use App\Entity\Assignment;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;

/**
 * Whether one person works at a performance, and as what.
 *
 * @extends AbstractType<array{works: bool, task: ?string}>
 */
final class WorksType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('works', CheckboxType::class, ['label' => $options['person'], 'translation_domain' => false, 'required' => false])
            ->add('task', TextType::class, ['label' => 'calendar.task', 'required' => false, 'constraints' => [new Length(max: Assignment::TASK_LENGTH)]]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['label' => false]);
        $resolver->setRequired('person');
        $resolver->setAllowedTypes('person', 'string');
    }
}
