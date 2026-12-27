<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Form;

use App\Entity\Contract\Scoped;
use App\Entity\Crew;
use App\Entity\Scope;
use App\Entity\User;
use App\Enum\CrewRole;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\DataMapperInterface;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * "Kept by" and "visible to everyone". Offers only what the user is allowed to choose,
 * so a forged value is refused as not being a choice.
 *
 * @extends AbstractType<Scope>
 */
final class ScopeType extends AbstractType implements DataMapperInterface
{
    public function __construct(
        private readonly Security $security,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $user = $this->security->getUser();
        $record = $options['record'];
        \assert($user instanceof User && $record instanceof Scoped);

        $keepers = $user->getCrews(CrewRole::Editor);
        // "Only me" has to mean the owner.
        if ($record->getOwner()->getId()->equals($user->getId())) {
            $keepers[] = null;
        }

        $builder->add('keeper', ChoiceType::class, [
            'label' => 'scope.keeper',
            'help' => 'scope.keeper_help',
            'choices' => $keepers,
            'choice_value' => static fn (?Crew $crew): string => $crew?->getId()->toRfc4122() ?? 'me',
            'choice_label' => fn (?Crew $crew): string => $crew?->getName() ?? $this->translator->trans('scope.keeper_me'),
            // Crew names are not translation keys.
            'choice_translation_domain' => false,
        ]);
        if ($user->mayShareWithEveryone()) {
            $builder->add('everyone', CheckboxType::class, [
                'label' => 'scope.everyone',
                'help' => $options['everyone_help'],
                'required' => false,
            ]);
        }
        $builder->setDataMapper($this);
    }

    /** @param \Traversable<string, FormInterface<mixed>> $forms */
    public function mapDataToForms(mixed $viewData, \Traversable $forms): void
    {
        $fields = iterator_to_array($forms);
        $scope = $viewData instanceof Scope ? $viewData : new Scope();
        $fields['keeper']->setData($scope->crew);
        if (isset($fields['everyone'])) {
            $fields['everyone']->setData($scope->everyone);
        }
    }

    /** @param \Traversable<string, FormInterface<mixed>> $forms */
    public function mapFormsToData(\Traversable $forms, mixed &$viewData): void
    {
        $fields = iterator_to_array($forms);
        $crew = $fields['keeper']->getData();
        $viewData = new Scope(
            $crew instanceof Crew ? $crew : null,
            isset($fields['everyone']) && true === $fields['everyone']->getData(),
        );
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Scope::class, 'empty_data' => null, 'label' => false, 'everyone_help' => 'scope.everyone_help']);
        $resolver->setRequired('record');
        $resolver->setAllowedTypes('record', Scoped::class);
        $resolver->setAllowedTypes('everyone_help', 'string');
    }
}
