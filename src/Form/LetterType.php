<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Form;

use App\Entity\Attachment;
use App\Entity\ContactLink;
use App\Sharing\Letter;
use App\Twig\AppExtension;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * No person and no file is ticked from the start: whoever sends them has to mean it.
 *
 * @extends AbstractType<Letter>
 */
final class LetterType extends AbstractType
{
    /** @param list<string> $locales */
    public function __construct(
        private readonly TranslatorInterface $translator,
        private readonly AppExtension $format,
        #[Autowire('%kernel.enabled_locales%')]
        private readonly array $locales,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $several = ['required' => false, 'multiple' => true, 'expanded' => true, 'attr' => ['class' => 'radios']];
        $builder
            ->add('to', EmailType::class, ['label' => 'letter.to', 'attr' => ['autocomplete' => 'off', 'list' => 'letter-addresses']])
            ->add('language', ChoiceType::class, [
                'label' => 'letter.language',
                'help' => 'letter.language_help',
                'choices' => $this->locales,
                'choice_label' => static fn (string $locale): string => mb_ucfirst((string) \Locale::getDisplayLanguage($locale, $locale)),
                'choice_translation_domain' => false,
            ])
            ->add('note', TextareaType::class, ['label' => 'letter.note', 'help' => 'letter.note_help', 'required' => false, 'attr' => ['rows' => 4]]);

        if ([] !== $options['parts']) {
            $builder->add('parts', ChoiceType::class, [
                ...$several,
                'label' => 'letter.parts',
                'choices' => $options['parts'],
                'choice_label' => static fn (string $part): string => 'letter.part_'.$part,
            ]);
        }
        if ([] !== $options['files']) {
            $builder->add('files', ChoiceType::class, [
                ...$several,
                'label' => 'letter.files',
                'help' => 'letter.files_help',
                'help_translation_parameters' => ['limit' => Letter::MAX_SIZE / 1_000_000],
                'choices' => $options['files'],
                'choice_value' => static fn (?Attachment $file): string => $file?->getId()->toRfc4122() ?? '',
                'choice_label' => $this->describe(...),
                'choice_translation_domain' => false,
                'choice_attr' => static fn (Attachment $file): array => Letter::sizeOf($file) > Letter::MAX_SIZE ? ['disabled' => 'disabled'] : [],
            ]);
        }
        if ([] !== $options['contacts']) {
            $builder->add('contacts', ChoiceType::class, [
                ...$several,
                'label' => 'letter.contacts',
                'help' => 'letter.contacts_help',
                'choices' => $options['contacts'],
                'choice_value' => static fn (?ContactLink $link): string => $link?->getId()->toRfc4122() ?? '',
                'choice_label' => static fn (ContactLink $link): string => implode(', ', array_filter([$link->getContact()?->getName(), $link->getRole()])),
                'choice_translation_domain' => false,
            ]);
        }
        $builder
            ->add('agreed', CheckboxType::class, ['label' => 'letter.agreed'])
            ->add('copy', CheckboxType::class, ['label' => 'letter.copy', 'required' => false]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Letter::class, 'parts' => [], 'files' => [], 'contacts' => []]);
        $resolver->setAllowedTypes('parts', 'string[]');
        $resolver->setAllowedTypes('files', Attachment::class.'[]');
        $resolver->setAllowedTypes('contacts', ContactLink::class.'[]');
    }

    private function describe(Attachment $file): string
    {
        $size = $file->isPhoto() ? null : $this->format->fileSize($file->getLatestRevision()->getSize());
        $tooBig = Letter::sizeOf($file) > Letter::MAX_SIZE ? $this->translator->trans('letter.file_too_big') : null;

        return implode(', ', array_filter([$file->getTitle(), $this->translator->trans('attachment.kind_'.$file->getKind()->value), $size, $tooBig]));
    }
}
