<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Calendar\SiteTime;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminDashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\Assets;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Dashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\MenuItem;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractDashboardController;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGenerator;
use Symfony\Component\HttpFoundation\Response;

#[AdminDashboard(routePath: '/admin', routeName: 'admin')]
final class DashboardController extends AbstractDashboardController
{
    public function __construct(private readonly AdminUrlGenerator $urls, private readonly SiteTime $siteTime)
    {
    }

    public function index(): Response
    {
        return $this->redirect($this->urls->setController(UserCrudController::class)->generateUrl());
    }

    public function configureDashboard(): Dashboard
    {
        return Dashboard::new()
            ->setTitle('CUG')
            ->setFaviconPath('images/icon.svg')
            ->setDefaultColorScheme('dark')
            ->setTranslationDomain('messages');
    }

    /** The same as DateFormat, in the letters that EasyAdmin wants. It also has to be told the time zone. */
    public function configureCrud(): Crud
    {
        return Crud::new()->setDateFormat('d. M. y')->setTimeFormat('HH:mm')->setDateTimeFormat('d. M. y, HH:mm')->setTimezone($this->siteTime->getZoneName());
    }

    public function configureAssets(): Assets
    {
        return Assets::new()->addCssFile('styles/admin.css');
    }

    public function configureMenuItems(): iterable
    {
        yield MenuItem::linkToUrl('admin.back', 'fa fa-arrow-left', $this->generateUrl('app_home'));
        yield MenuItem::linkTo(UserCrudController::class, 'admin.users', 'fa fa-user');
        yield MenuItem::linkTo(InvitationCrudController::class, 'invitation.plural', 'fa fa-envelope');
        yield MenuItem::linkTo(CrewCrudController::class, 'admin.crews', 'fa fa-users');
        yield MenuItem::linkTo(CrewMembershipCrudController::class, 'admin.memberships', 'fa fa-id-badge');
        yield MenuItem::linkToUrl('claim.title', 'fa fa-building-circle-check', $this->generateUrl('app_claim_index'));
        yield MenuItem::linkTo(IdeaCrudController::class, 'admin.ideas', 'fa fa-lightbulb');
        yield MenuItem::linkToUrl('mail_check.title', 'fa fa-paper-plane', $this->generateUrl('app_admin_mail'));
        yield MenuItem::linkToUrl('unbound.manage', 'fa fa-mobile-screen', $this->generateUrl('app_admin_unbound'));
        yield MenuItem::linkTo(ActivityEntryCrudController::class, 'admin.activity', 'fa fa-clock-rotate-left');
        yield MenuItem::linkToUrl('admin.status_title', 'fa fa-heart-pulse', $this->generateUrl('app_admin_status'));
    }
}
