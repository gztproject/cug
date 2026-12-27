<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Crew;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;

/** @extends AbstractCrudController<Crew> */
final class CrewCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Crew::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('admin.crew')
            ->setEntityLabelInPlural('admin.crews')
            // Whole texts, because the noun changes its form in Slovenian.
            ->setPageTitle(Crud::PAGE_NEW, 'admin.new_crew')
            ->setPageTitle(Crud::PAGE_EDIT, 'admin.edit_crew')
            ->setDefaultSort(['name' => 'ASC'])
            ->setSearchFields(['name', 'slug']);
    }

    public function configureActions(Actions $actions): Actions
    {
        // A crew keeps venues and files, which would have nobody left.
        return $actions
            ->disable(Action::DELETE, Action::BATCH_DELETE, Action::DETAIL)
            ->update(Crud::PAGE_INDEX, Action::NEW, static fn (Action $action): Action => $action->setLabel('admin.new_crew'));
    }

    public function configureFields(string $pageName): iterable
    {
        yield TextField::new('name', 'admin.name');
        yield TextField::new('slug', 'admin.slug')->setHelp('admin.slug_help');
    }
}
