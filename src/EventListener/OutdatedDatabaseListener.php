<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\EventListener;

use App\Command\UpdateDatabaseCommand;
use App\Service\DatabaseUpdate;
use Doctrine\DBAL\Exception\DriverException;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\Translation\LocaleSwitcher;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Twig\Environment;

/**
 * The container updates the tables when it starts. If that failed, a page of its own says so.
 *
 * It comes before everything that writes a long error into the log or asks who is signed in:
 * that, and the ordinary error page, may need the very table that isn't right yet.
 */
#[AsEventListener(priority: 64)]
final readonly class OutdatedDatabaseListener
{
    /** @param list<string> $locales */
    public function __construct(
        private DatabaseUpdate $update,
        private Environment $twig,
        private LocaleSwitcher $localeSwitcher,
        private LoggerInterface $logger,
        private CacheInterface $cache,
        #[Autowire('%kernel.enabled_locales%')]
        private array $locales,
    ) {
    }

    public function __invoke(ExceptionEvent $event): void
    {
        if (!$this->isExplainedByOldTables($event->getThrowable())) {
            return;
        }
        $command = 'docker compose exec app php bin/console '.UpdateDatabaseCommand::NAME;
        $this->cache->get('outdated_database_logged', function (ItemInterface $item) use ($command): bool {
            $item->expiresAfter(3600);
            $this->logger->critical('The database is older than this version of CUG. Update it with: '.$command);

            return true;
        });

        // The health check answers in one line, also to somebody whose session needs a table that isn't right yet.
        if (str_starts_with($event->getRequest()->getPathInfo(), '/healthz')) {
            $event->setResponse(new Response("database outdated\n", Response::HTTP_SERVICE_UNAVAILABLE, ['Content-Type' => 'text/plain', 'Cache-Control' => 'no-store']));

            return;
        }

        $language = $event->getRequest()->cookies->getString(UserLocaleListener::COOKIE);
        if (\in_array($language, $this->locales, true)) {
            $this->localeSwitcher->setLocale($language);
        }
        $event->setResponse(new Response(
            $this->twig->render('error/outdated_database.html.twig', ['command' => $command]),
            Response::HTTP_SERVICE_UNAVAILABLE,
            ['Cache-Control' => 'no-store'],
        ));
    }

    private function isExplainedByOldTables(\Throwable $error): bool
    {
        for ($cause = $error; null !== $cause; $cause = $cause->getPrevious()) {
            if ($cause instanceof DriverException) {
                try {
                    return $this->update->isPending();
                } catch (\Throwable) {
                    return false;
                }
            }
        }

        return false;
    }
}
