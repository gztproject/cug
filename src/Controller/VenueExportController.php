<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Venue;
use App\Exchange\ExchangeFormat;
use App\Exchange\InvalidExchangeFile;
use App\Exchange\VenueExporter;
use App\Repository\VenueRepository;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\String\Slugger\SluggerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Venues as a file for another installation. */
final class VenueExportController extends AppController
{
    /**
     * @param ?string $venue only this one, when somebody comes from its page
     * @param bool    $all   with every box ticked that may be ticked without a second thought
     */
    #[Route('/venues/export', name: 'app_venue_export', methods: ['GET', 'POST'])]
    public function __invoke(
        Request $request,
        VenueRepository $venues,
        VenueExporter $exporter,
        ClockInterface $clock,
        SluggerInterface $slugger,
        TranslatorInterface $translator,
        #[MapQueryParameter] ?string $venue = null,
        #[MapQueryParameter] bool $all = false,
    ): Response {
        // Everything else follows from this list: what isn't in it can't be exported.
        $offered = $venues->findAllVisibleTo($this->currentUser());
        if (null !== $venue) {
            $offered = array_values(array_filter($offered, static fn (Venue $one): bool => $one->getId()->toRfc4122() === strtolower($venue)));
            if ([] === $offered) {
                throw $this->createNotFoundException();
            }
        }
        $chosen = array_filter($offered, static fn (Venue $one): bool => null !== $venue || ($all && $one->isVisibleToEveryone()));
        $withPrivate = false;
        $error = null;
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('export', $request->request->getString('_token'))) {
                throw $this->createAccessDeniedException();
            }
            $ids = $request->request->all('venues');
            $withPrivate = $request->request->getBoolean('with_private');
            $chosen = array_values(array_filter($offered, static fn (Venue $one): bool => \in_array($one->getId()->toRfc4122(), $ids, true)));
            $error = match (true) {
                [] === $chosen => 'export.nothing_chosen',
                !$withPrivate && !array_all($chosen, static fn (Venue $one): bool => $one->isVisibleToEveryone()) => 'export.private_unconfirmed',
                default => null,
            };
            if (null === $error) {
                try {
                    $name = 1 === \count($chosen) ? $slugger->slug($chosen[0]->getName())->lower()->truncate(80)->toString() : 'cug-'.$clock->now()->format('Y-m-d');

                    return new Response($exporter->export($chosen), headers: [
                        'Content-Type' => 'application/json',
                        'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, ($name ?: 'cug').'.'.ExchangeFormat::EXTENSION),
                        'Cache-Control' => 'no-store',
                    ]);
                } catch (InvalidExchangeFile $problem) {
                    $error = $translator->trans($problem->reason, $problem->parameters);
                }
            }
        }

        return $this->render('venue/export.html.twig', [
            'shared' => array_filter($offered, static fn (Venue $one): bool => $one->isVisibleToEveryone()),
            'private' => array_filter($offered, static fn (Venue $one): bool => !$one->isVisibleToEveryone()),
            'chosen' => array_map(static fn (Venue $one): string => $one->getId()->toRfc4122(), array_values($chosen)),
            'single' => null === $venue ? null : $offered[0],
            'with_private' => $withPrivate,
            'error' => $error,
        ], new Response(status: null === $error ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY));
    }
}
