<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Form;

use App\Entity\Assignment;
use App\Enum\Answer;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;

/**
 * Whether one person works at a performance, as what, and what they said to it.
 *
 * @extends AbstractType<array{works: bool, task: ?string, answer: ?Answer}>
 */
final class WorksType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('works', CheckboxType::class, ['label' => $options['person'], 'translation_domain' => false, 'required' => false])
            ->add('task', TextType::class, ['label' => 'calendar.task', 'required' => false, 'constraints' => [new Length(max: Assignment::TASK_LENGTH)]])
            ->add('answer', EnumType::class, [
                'class' => Answer::class,
                'label' => 'answer.label',
                'choice_label' => static fn (Answer $answer): string => $answer->label(),
            ]);
    }

    /** The page says who has no account: nobody else is told or asked on their behalf. */
    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        $view->vars['outside'] = $options['outside'];
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['label' => false, 'outside' => false]);
        $resolver->setRequired('person');
        $resolver->setAllowedTypes('person', 'string');
        $resolver->setAllowedTypes('outside', 'bool');
    }
}
