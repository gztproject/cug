<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Crew;
use App\Entity\CrewMembership;
use App\Entity\User;
use App\Enum\CrewRole;
use App\Form\CrewRoleType;
use App\Form\PasswordRules;
use App\OAuth\DeviceRegistry;
use App\Repository\CrewRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\KeyValueStore;
use EasyCorp\Bundle\EasyAdminBundle\Context\AdminContext;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Dto\EntityDto;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\EmailField;
use EasyCorp\Bundle\EasyAdminBundle\Field\Field;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Validator\Constraints\NotNull;
use Symfony\Contracts\Translation\TranslatorInterface;

/** @extends AbstractCrudController<User> */
final class UserCrudController extends AbstractCrudController
{
    public function __construct(
        private readonly UserPasswordHasherInterface $hasher,
        private readonly UserRepository $users,
        private readonly EntityManagerInterface $entityManager,
        private readonly TranslatorInterface $translator,
        private readonly DeviceRegistry $devices,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return User::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('admin.user')
            ->setEntityLabelInPlural('admin.users')
            // Whole texts, because the noun changes its form in Slovenian.
            ->setPageTitle(Crud::PAGE_NEW, 'admin.new_user')
            ->setPageTitle(Crud::PAGE_EDIT, 'admin.edit_user')
            ->setDefaultSort(['name' => 'ASC'])
            ->setSearchFields(['name', 'email'])
            ->setHelp(Crud::PAGE_EDIT, 'admin.user_help');
    }

    public function configureActions(Actions $actions): Actions
    {
        // Disabled rather than deleted: records keep pointing at whoever made them.
        return $actions
            ->disable(Action::DELETE, Action::BATCH_DELETE, Action::DETAIL)
            ->update(Crud::PAGE_INDEX, Action::NEW, static fn (Action $action): Action => $action->setLabel('admin.new_user'));
    }

    public function configureFields(string $pageName): iterable
    {
        yield TextField::new('name', 'admin.name');
        yield EmailField::new('email', 'admin.email');
        yield BooleanField::new('admin', 'admin.is_admin')->renderAsSwitch(false)->setHelp('admin.is_admin_help');
        yield BooleanField::new('active', 'admin.is_active')->renderAsSwitch(false)->setHelp('admin.is_active_help');
        yield BooleanField::new('linkedToOidc', 'admin.linked')->renderAsSwitch(false)->hideOnForm();
        yield DateTimeField::new('lastLoginAt', 'admin.last_login')->hideOnForm();
        yield TextField::new('newPassword', 'admin.password')
            ->onlyOnForms()
            ->setFormType(PasswordType::class)
            ->setFormTypeOptions([
                'mapped' => false,
                'required' => Crud::PAGE_NEW === $pageName,
                'constraints' => Crud::PAGE_NEW === $pageName ? PasswordRules::constraints() : \array_slice(PasswordRules::constraints(), 1),
                'attr' => ['autocomplete' => 'new-password'],
            ])
            ->setHelp(Crud::PAGE_NEW === $pageName ? 'account.password_help' : 'admin.password_keep');
        if (Crud::PAGE_NEW === $pageName) {
            // Everybody belongs to a crew.
            yield Field::new('crew', 'admin.crew_column')->onlyOnForms()->setFormType(EntityType::class)->setFormTypeOptions([
                'mapped' => false,
                'class' => Crew::class,
                'query_builder' => static fn (CrewRepository $crews): QueryBuilder => $crews->createQueryBuilder('c')->orderBy('c.name', 'ASC'),
                'placeholder' => '',
                'constraints' => [new NotNull()],
            ]);
            yield Field::new('role', 'admin.role')->onlyOnForms()->setFormType(CrewRoleType::class)->setFormTypeOptions(['mapped' => false, 'help' => null, 'data' => CrewRole::Editor]);
        }
        if (Crud::PAGE_EDIT === $pageName) {
            yield BooleanField::new('unlink', 'admin.unlink')->onlyOnForms()->setFormTypeOptions(['mapped' => false, 'required' => false])->setHelp('admin.unlink_help');
        }
    }

    public function edit(AdminContext $context): KeyValueStore|Response
    {
        $result = parent::edit($context);

        // Not saved. Administrators who edit themselves are also the user in the session,
        // which would keep the refused values and end, as if the account had changed.
        $user = $context->getEntity()->getInstance();
        if (!$result instanceof Response && $user instanceof User) {
            $this->entityManager->refresh($user);
        }

        return $result;
    }

    /** A new password ends the user's sessions, and phones go with them. */
    public function updateEntity(EntityManagerInterface $entityManager, $entityInstance): void
    {
        $before = $entityManager->getUnitOfWork()->getOriginalEntityData($entityInstance)['passwordHash'] ?? null;
        parent::updateEntity($entityManager, $entityInstance);
        if ($entityInstance->getPassword() !== $before) {
            $this->devices->disconnectAll($entityInstance);
        }
    }

    /** @return FormBuilderInterface<mixed> */
    public function createNewFormBuilder(EntityDto $entityDto, KeyValueStore $formOptions, AdminContext $context): FormBuilderInterface
    {
        return $this->withAccountRules(parent::createNewFormBuilder($entityDto, $formOptions, $context));
    }

    /** @return FormBuilderInterface<mixed> */
    public function createEditFormBuilder(EntityDto $entityDto, KeyValueStore $formOptions, AdminContext $context): FormBuilderInterface
    {
        return $this->withAccountRules(parent::createEditFormBuilder($entityDto, $formOptions, $context));
    }

    /**
     * @param FormBuilderInterface<mixed> $builder
     *
     * @return FormBuilderInterface<mixed>
     */
    private function withAccountRules(FormBuilderInterface $builder): FormBuilderInterface
    {
        return $builder->addEventListener(FormEvents::POST_SUBMIT, function (FormEvent $event): void {
            $form = $event->getForm();
            $user = $event->getData();
            if (!$user instanceof User || !$form->has('newPassword')) {
                return;
            }

            $password = $form->get('newPassword')->getData();
            if (\is_string($password) && '' !== $password && $form->get('newPassword')->isValid()) {
                $user->setPasswordHash($this->hasher->hashPassword($user, $password));
            }
            if ($form->has('unlink') && true === $form->get('unlink')->getData()) {
                $user->unlinkOidc();
            }

            if ($form->has('crew')) {
                [$crew, $role] = [$form->get('crew')->getData(), $form->get('role')->getData()];
                if ($crew instanceof Crew && $role instanceof CrewRole) {
                    CrewMembership::of($user, $crew, $role);
                }
            }

            $sameAddress = null === $user->getPassword() ? null : $this->users->findLocalByEmail($user->getEmail());
            if (null !== $sameAddress && !$sameAddress->getId()->equals($user->getId())) {
                $form->get('email')->addError(new FormError($this->translator->trans('user.email_taken', domain: 'validators')));
            }
            if (!($user->isAdmin() && $user->isActive()) && !$this->users->hasOtherActiveAdmin($user)) {
                $form->get('admin')->addError(new FormError($this->translator->trans('user.last_admin', domain: 'validators')));
            }
        });
    }
}
