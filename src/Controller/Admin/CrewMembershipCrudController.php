<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\CrewMembership;
use App\Enum\CrewRole;
use App\Enum\MembershipSource;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;

use function Symfony\Component\Translation\t;

/** @extends AbstractCrudController<CrewMembership> */
final class CrewMembershipCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return CrewMembership::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('admin.membership')
            ->setEntityLabelInPlural('admin.memberships')
            // Whole texts, because the noun changes its form in Slovenian.
            ->setPageTitle(Crud::PAGE_NEW, 'admin.new_membership')
            ->setPageTitle(Crud::PAGE_EDIT, 'admin.edit_membership')
            ->setDefaultSort(['crew.name' => 'ASC', 'user.name' => 'ASC'])
            ->setSearchFields(['crew.name', 'user.name', 'user.email']);
    }

    public function configureActions(Actions $actions): Actions
    {
        return $actions
            ->disable(Action::DETAIL, Action::BATCH_DELETE)
            ->update(Crud::PAGE_INDEX, Action::NEW, static fn (Action $action): Action => $action->setLabel('admin.new_membership'));
    }

    public function configureFields(string $pageName): iterable
    {
        yield AssociationField::new('user', 'admin.user_column')->setSortProperty('name');
        yield AssociationField::new('crew', 'admin.crew_column')->setSortProperty('name');
        yield ChoiceField::new('role', 'admin.role')->setTranslatableChoices([
            CrewRole::Viewer->value => t('role.viewer'),
            CrewRole::Editor->value => t('role.editor'),
            CrewRole::Administrator->value => t('role.admin'),
        ])->hideOnForm();
        yield ChoiceField::new('role', 'admin.role')->setChoices([
            'role.viewer' => CrewRole::Viewer,
            'role.editor' => CrewRole::Editor,
            'role.admin' => CrewRole::Administrator,
        ])->onlyOnForms()->setHelp('admin.role_help');
        yield ChoiceField::new('source', 'admin.source')->setTranslatableChoices([
            MembershipSource::Manual->value => t('admin.source_manual'),
            MembershipSource::Oidc->value => t('admin.source_oidc'),
        ])->hideOnForm();
    }
}
