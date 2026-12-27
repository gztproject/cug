<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Form;

use App\Entity\Contact;
use App\Entity\ContactLink;
use App\Entity\User;
use App\Entity\Venue;
use App\Repository\ContactRepository;
use App\Security\ScopePolicy;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/** @extends AbstractType<ContactLink> */
final class ContactLinkType extends AbstractType
{
    public function __construct(
        private readonly Security $security,
        private readonly ContactRepository $contacts,
        private readonly ScopePolicy $policy,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        if (true === $options['with_contact']) {
            $user = $this->security->getUser();
            \assert($user instanceof User);
            $builder->add('contact', ChoiceType::class, [
                'label' => 'contact.existing',
                'placeholder' => 'contact.choose',
                'choices' => array_filter($this->contacts->findAllVisibleTo($user), fn (Contact $contact): bool => $this->policy->canEdit($contact, $user)),
                'choice_value' => static fn (?Contact $contact): string => $contact?->getId()->toRfc4122() ?? '',
                'choice_label' => static fn (Contact $contact): string => null === $contact->getOrganisation() ? $contact->getName() : \sprintf('%s (%s)', $contact->getName(), $contact->getOrganisation()),
                'choice_translation_domain' => false,
            ]);
        }
        $link = $builder->getData();
        \assert($link instanceof ContactLink);
        $place = $link->getPlace() instanceof Venue ? 'venue' : 'show';
        $builder->add('role', TextType::class, ['label' => 'contact.role_at_'.$place, 'help' => 'contact.role_help_at_'.$place, 'required' => false]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => ContactLink::class, 'with_contact' => true]);
        $resolver->setAllowedTypes('with_contact', 'bool');
    }
}
