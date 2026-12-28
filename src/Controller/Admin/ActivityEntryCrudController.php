<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\ActivityEntry;
use App\Enum\ActivityAction;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\ArrayField;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;

use function Symfony\Component\Translation\t;

/** @extends AbstractCrudController<ActivityEntry> */
final class ActivityEntryCrudController extends AbstractCrudController
{
    /** Short class names, as the activity log stores them. */
    private const array KINDS = [
        'Venue', 'Space', 'SeatingPlan', 'Contact', 'VenueContact', 'EquipmentItem', 'Show', 'Performance', 'ShowContact', 'Attachment', 'AttachmentRevision', 'Patch', 'PatchRevision', 'VenueFeedback', 'VenueClaim', 'VenueLink', 'VenueOrigin', 'User', 'Crew', 'CrewMembership', 'Invitation', 'AppRelease',
    ];

    public static function getEntityFqcn(): string
    {
        return ActivityEntry::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('admin.activity')
            ->setEntityLabelInPlural('admin.activity')
            ->setDefaultSort(['occurredAt' => 'DESC'])
            ->setHelp(Crud::PAGE_INDEX, 'admin.activity_help')
            ->setSearchFields(['subjectLabel', 'actor.name'])
            ->overrideTemplates(['label/null' => 'admin/blank.html.twig', 'label/empty' => 'admin/blank.html.twig']);
    }

    public function configureActions(Actions $actions): Actions
    {
        return $actions->disable(Action::NEW, Action::EDIT, Action::DELETE, Action::BATCH_DELETE, Action::DETAIL);
    }

    public function configureFields(string $pageName): iterable
    {
        $actions = [];
        foreach (ActivityAction::cases() as $action) {
            $actions[$action->value] = t('activity.'.$action->value);
        }
        $kinds = [];
        foreach (self::KINDS as $kind) {
            $kinds[$kind] = t('activity.kind.'.$kind);
        }

        yield DateTimeField::new('occurredAt', 'admin.when');
        yield AssociationField::new('actor', 'admin.who')->setSortProperty('name');
        yield ChoiceField::new('action', 'admin.what')->setTranslatableChoices($actions);
        yield ChoiceField::new('subjectType', 'admin.type')->setTranslatableChoices($kinds);
        yield TextField::new('subjectLabel', 'admin.record');
        yield AssociationField::new('crew', 'admin.crew_column')->setSortProperty('name');
        yield ArrayField::new('changedFields', 'admin.fields');
    }
}
