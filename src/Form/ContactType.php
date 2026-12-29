<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Form;

use App\Entity\Contact;
use App\Entity\Show;
use App\Entity\User;
use App\Entity\Venue;
use App\Repository\CrewMembershipRepository;
use App\Security\Permission;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Event\PostSubmitEvent;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\TelType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Contracts\Translation\TranslatorInterface;

/** @extends AbstractType<Contact> */
final class ContactType extends AbstractType
{
    public function __construct(
        private readonly Security $security,
        private readonly CrewMembershipRepository $memberships,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('name', TextType::class, ['label' => 'contact.name', 'empty_data' => '']);
        if (null !== $options['role_at']) {
            $place = $options['role_at'] instanceof Venue ? 'venue' : 'show';
            $builder->add('role', TextType::class, [
                'label' => 'contact.role_at_'.$place,
                'help' => 'contact.role_help_at_'.$place,
                'required' => false,
                'mapped' => false,
                'constraints' => [new Length(max: 120)],
            ]);
        }
        $builder
            ->add('organisation', TextType::class, ['label' => 'contact.organisation', 'required' => false])
            ->add('phone', TelType::class, ['label' => 'contact.phone', 'required' => false])
            ->add('email', EmailType::class, ['label' => 'contact.email', 'required' => false])
            ->add('account', ChoiceType::class, [
                'label' => 'contact.account',
                'help' => 'contact.account_help',
                'required' => false,
                'placeholder' => 'contact.account_none',
                'choices' => $this->people($builder->getData()),
                'choice_value' => static fn (?User $user): string => $user?->getUserIdentifier() ?? '',
                'choice_label' => static fn (User $user): string => $user->getName(),
                'choice_translation_domain' => false,
            ])
            ->add('remarks', TextareaType::class, ['label' => 'contact.remarks', 'required' => false])
            ->add('scope', ScopeType::class, ['record' => $builder->getData(), 'everyone_help' => 'contact.everyone_help']);
        $user = $this->security->getUser();
        // Only whoever leads a crew with a calendar has a use for it: they are the ones who put people on dates.
        if ($user instanceof User && [] !== $user->getLedCalendarCrews()) {
            $builder
                ->add('worksWithCrew', CheckboxType::class, ['label' => 'contact.works', 'help' => 'contact.works_help', 'required' => false])
                ->addEventListener(FormEvents::POST_SUBMIT, function (PostSubmitEvent $event): void {
                    $contact = $event->getData();
                    $crew = $contact instanceof Contact ? $contact->getCrew() : null;
                    if ($contact instanceof Contact && $contact->worksWithCrew() && null !== $crew && !($crew->isCalendarEnabled() && $this->security->isGranted(Permission::MANAGE, $crew))) {
                        $event->getForm()->get('worksWithCrew')->addError(new FormError($this->translator->trans('contact.works_needs_lead', domain: 'validators')));
                    }
                });
        }
    }

    /** @return list<User> everybody from the user's own crews, and whoever is linked already */
    private function people(mixed $contact): array
    {
        $user = $this->security->getUser();
        \assert($user instanceof User && $contact instanceof Contact);
        $people = [];
        foreach ($user->getCrews() as $crew) {
            foreach ($this->memberships->findIn($crew) as $membership) {
                $people[$membership->getUser()->getUserIdentifier()] = $membership->getUser();
            }
        }
        if (null !== $contact->getAccount()) {
            $people[$contact->getAccount()->getUserIdentifier()] = $contact->getAccount();
        }
        usort($people, static fn (User $a, User $b): int => strcasecmp($a->getName(), $b->getName()));

        return $people;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Contact::class, 'role_at' => null]);
        $resolver->setAllowedTypes('role_at', ['null', Venue::class, Show::class]);
    }
}
