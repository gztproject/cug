<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Form;

use App\AppRelease\Apk;
use App\Repository\AppReleaseRepository;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Validator\Constraints\File;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotNull;
use Symfony\Component\Validator\Constraints\Regex;
use Symfony\Contracts\Translation\TranslatorInterface;

/** @extends AbstractType<array{file: ?UploadedFile, version: ?string, note: ?string}> */
final class AppReleaseType extends AbstractType
{
    public function __construct(
        #[Autowire(env: 'int:MAX_UPLOAD_MB')]
        private readonly int $maxUploadMb,
        private readonly AppReleaseRepository $releases,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('file', FileType::class, [
                'label' => 'unbound.file',
                'help' => 'unbound.file_help',
                'help_translation_parameters' => ['size' => $this->maxUploadMb],
                'attr' => ['accept' => '.apk,application/vnd.android.package-archive'],
                'constraints' => [new NotNull(message: 'attachment.file_missing'), new File(maxSize: $this->maxUploadMb.'Mi')],
            ])
            ->add('version', TextType::class, [
                'label' => 'unbound.version',
                'help' => 'unbound.version_help',
                'required' => false,
                'constraints' => [new Length(max: 40), new Regex('/^'.Apk::VERSION.'$/D', message: 'unbound.version_invalid')],
            ])
            ->add('note', TextareaType::class, ['label' => 'unbound.note', 'help' => 'unbound.note_help', 'required' => false, 'constraints' => [new Length(max: 4000)]])
            ->addEventListener(FormEvents::POST_SUBMIT, $this->check(...), -10);
    }

    /** What the fields can't say one by one. */
    private function check(FormEvent $event): void
    {
        $form = $event->getForm();
        $file = $form->get('file')->getData();
        if (!$form->isValid() || !$file instanceof UploadedFile) {
            return;
        }
        if ('apk' !== strtolower($file->getClientOriginalExtension()) || !Apk::isOne($file->getPathname())) {
            $this->refuse($form->get('file'), 'unbound.not_an_apk');

            return;
        }
        $typed = $form->get('version')->getData();
        $version = \is_string($typed) ? $typed : Apk::versionIn($file->getClientOriginalName());
        if (null === $version || mb_strlen($version) > 40) {
            $this->refuse($form->get('version'), 'unbound.version_unknown');
        } elseif (null !== $this->releases->findOneBy(['version' => $version])) {
            $this->refuse($form->get('version'), 'unbound.version_taken', ['version' => $version]);
        }
    }

    /**
     * @param FormInterface<mixed>  $field
     * @param array<string, string> $parameters
     */
    private function refuse(FormInterface $field, string $message, array $parameters = []): void
    {
        $field->addError(new FormError($this->translator->trans($message, $parameters)));
    }
}
