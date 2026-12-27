<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Form;

use App\Entity\VenueFeedback;
use App\Enum\VenueTopic;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/** @extends AbstractType<VenueFeedback> */
final class FeedbackType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('topic', EnumType::class, ['class' => VenueTopic::class, 'label' => 'feedback.topic', 'required' => false, 'placeholder' => 'feedback.topic_none', 'choice_label' => static fn (VenueTopic $topic): string => 'feedback.topic_'.$topic->value])
            ->add('message', TextareaType::class, ['label' => 'feedback.message', 'help' => 'feedback.message_help']);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => VenueFeedback::class, 'validation_groups' => ['report']]);
    }
}
