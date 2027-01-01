<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\EventListener;

use App\Api\Problem;
use App\Entity\User;
use App\Mcp\Endpoint;
use App\Security\AdminView;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Twig\Environment;

/**
 * Everybody who uses the site belongs to a crew. Somebody in none can only accept an invitation and
 * look after their own account. Whatever they kept stays, and is theirs again once they are in a crew.
 */
// After the firewall and after the language is chosen.
#[AsEventListener(priority: 5)]
final readonly class RequireCrewListener
{
    /** Beginnings of route names. */
    private const array OPEN = ['app_account', 'app_admin_view', 'app_avatar', 'app_device_', 'app_health', 'app_invitation_accept', 'app_invitation_join', 'app_login', 'app_logout', 'app_oidc_', 'app_phone_', 'app_preference', 'app_push_', '_'];

    public function __construct(
        private Security $security,
        private AdminView $adminView,
        private Environment $twig,
    ) {
    }

    public function __invoke(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }
        $request = $event->getRequest();
        $route = $request->attributes->getString('_route');
        if (array_any(self::OPEN, static fn (string $open): bool => str_starts_with($route, $open))) {
            return;
        }

        $user = $this->security->getUser();
        if (!$user instanceof User || $user->hasCrew() || $this->adminView->isOn($user)) {
            return;
        }

        if (str_starts_with($request->getPathInfo(), '/api/') || Endpoint::isAsked($request)) {
            throw new Problem(403, 'no-crew', 'api.without_crew');
        }
        $event->setResponse(new Response($this->twig->render('account/no_crew.html.twig'), Response::HTTP_FORBIDDEN));
    }
}
