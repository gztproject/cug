<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Invitation;
use App\Enum\CrewRole;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateField;
use EasyCorp\Bundle\EasyAdminBundle\Field\EmailField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;

use function Symfony\Component\Translation\t;

/**
 * Who was invited and hasn't come yet. A new link and withdrawing are on the page of the crew.
 *
 * @extends AbstractCrudController<Invitation>
 */
final class InvitationCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Invitation::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('admin.invitation')
            ->setEntityLabelInPlural('invitation.plural')
            ->setDefaultSort(['createdAt' => 'DESC'])
            ->setSearchFields(['name', 'email', 'crew.name'])
            ->overrideTemplates(['label/null' => 'admin/blank.html.twig']);
    }

    public function configureActions(Actions $actions): Actions
    {
        return $actions
            ->disable(Action::NEW, Action::EDIT, Action::DETAIL, Action::DELETE, Action::BATCH_DELETE)
            ->add(Crud::PAGE_INDEX, UserCrudController::inviteAction($this->generateUrl('app_admin_invite')))
            ->add(Crud::PAGE_INDEX, Action::new('crew', 'admin.open_crew')->linkToUrl(fn (Invitation $invitation): string => $this->generateUrl('app_crew_show', ['id' => $invitation->getCrew()->getId(), '_fragment' => 'invitations'])));
    }

    public function configureFields(string $pageName): iterable
    {
        yield TextField::new('name', 'admin.name');
        yield EmailField::new('email', 'admin.email');
        yield AssociationField::new('crew', 'admin.crew_column')->setSortProperty('name');
        yield ChoiceField::new('role', 'admin.role')->setTranslatableChoices([
            CrewRole::Viewer->value => t('role.viewer'),
            CrewRole::Editor->value => t('role.editor'),
            CrewRole::Administrator->value => t('role.admin'),
        ]);
        yield AssociationField::new('createdBy', 'admin.invited_by')->setSortProperty('name');
        yield DateField::new('expiresAt', 'admin.valid_until');
    }
}
