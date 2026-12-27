<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Form;

use App\Entity\Attachment;
use App\Entity\Performance;
use App\Entity\Show;
use App\Entity\Space;
use App\Entity\Venue;
use App\Enum\AttachmentKind;
use App\Service\RecordPresenter;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\All;
use Symfony\Component\Validator\Constraints\Count;
use Symfony\Component\Validator\Constraints\File;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Details of a file and, with "with_files", the first upload.
 *
 * @extends AbstractType<Attachment>
 */
final class AttachmentType extends AbstractType
{
    public function __construct(
        #[Autowire(env: 'int:MAX_UPLOAD_MB')]
        private readonly int $maxUploadMb,
        private readonly TranslatorInterface $translator,
        private readonly RecordPresenter $presenter,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $attachment = $builder->getData();
        \assert($attachment instanceof Attachment);
        $withFiles = true === $options['with_files'];

        if ($withFiles) {
            $builder->add('files', FileType::class, [
                'label' => 'attachment.files',
                'help' => 'attachment.files_help',
                'help_translation_parameters' => ['size' => $this->maxUploadMb],
                'mapped' => false,
                'multiple' => true,
                'attr' => AttachmentKind::Photo === $attachment->getKind() ? ['accept' => 'image/*,.heic,.heif'] : [],
                'constraints' => [
                    new Count(min: 1, minMessage: 'attachment.file_missing'),
                    new All([new File(maxSize: $this->maxUploadMb.'Mi')]),
                ],
            ]);
        }
        $builder
            ->add('kind', EnumType::class, ['class' => AttachmentKind::class, 'label' => 'attachment.kind', 'choice_label' => static fn (AttachmentKind $kind): string => 'attachment.kind_'.$kind->value])
            ->add('title', TextType::class, [
                'label' => 'attachment.title',
                'help' => $withFiles ? 'attachment.title_help' : null,
                'required' => !$withFiles,
                'mapped' => !$withFiles,
                'empty_data' => '',
                'constraints' => [new Length(max: 200)],
            ]);
        \assert(\is_array($options['targets']));
        if (\count($options['targets']) > 1) {
            $builder->add('target', ChoiceType::class, [
                'label' => 'attachment.target',
                'choices' => $options['targets'],
                'choice_value' => static fn (Venue|Space|Show|Performance|null $target): string => $target?->getId()->toRfc4122() ?? '',
                'choice_label' => fn (Venue|Space|Show|Performance $target): string => match (true) {
                    $target instanceof Venue => $this->translator->trans('space.whole_venue'),
                    $target instanceof Show => $this->translator->trans('show.whole_show'),
                    $target instanceof Performance => $this->presenter->whereAndWhen($target),
                    default => $target->getName(),
                },
                // Names are not translation keys.
                'choice_translation_domain' => false,
                'setter' => static function (Attachment $attachment, Venue|Space|Show|Performance|null $target): void {
                    if (null !== $target) {
                        $attachment->moveTo($target);
                    }
                },
            ]);
        }
        if ($withFiles) {
            $builder->add('note', TextType::class, ['label' => 'attachment.note', 'required' => false, 'mapped' => false, 'constraints' => [new Length(max: 2000)]]);
        }
        $builder->add('scope', ScopeType::class, ['record' => $attachment, 'everyone_help' => 'attachment.everyone_help']);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Attachment::class,
            'with_files' => false,
            // Where the file can hang, when there is a choice.
            'targets' => [],
            // An upload takes its title from the file name, so only the edit form insists on one.
            'validation_groups' => static fn (FormInterface $form): array => true === $form->getConfig()->getOption('with_files') ? ['Default'] : ['Default', 'details'],
        ]);
        $resolver->setAllowedTypes('with_files', 'bool');
        $resolver->setAllowedTypes('targets', 'array');
    }
}
