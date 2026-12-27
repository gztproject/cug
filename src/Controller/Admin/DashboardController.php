<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Controller\Admin;

use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminDashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\Assets;
use EasyCorp\Bundle\EasyAdminBundle\Config\Dashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\MenuItem;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractDashboardController;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGenerator;
use Symfony\Component\HttpFoundation\Response;

#[AdminDashboard(routePath: '/admin', routeName: 'admin')]
final class DashboardController extends AbstractDashboardController
{
    public function __construct(private readonly AdminUrlGenerator $urls)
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

    public function configureAssets(): Assets
    {
        return Assets::new()->addCssFile('styles/admin.css');
    }

    public function configureMenuItems(): iterable
    {
        yield MenuItem::linkToRoute('admin.back', 'fa fa-arrow-left', 'app_home');
        yield MenuItem::linkTo(UserCrudController::class, 'admin.users', 'fa fa-user');
        yield MenuItem::linkTo(CrewCrudController::class, 'admin.crews', 'fa fa-users');
        yield MenuItem::linkTo(CrewMembershipCrudController::class, 'admin.memberships', 'fa fa-id-badge');
        yield MenuItem::linkToRoute('claim.title', 'fa fa-building-circle-check', 'app_claim_index');
        yield MenuItem::linkTo(IdeaCrudController::class, 'admin.ideas', 'fa fa-lightbulb');
        yield MenuItem::linkTo(ActivityEntryCrudController::class, 'admin.activity', 'fa fa-clock-rotate-left');
    }
}
