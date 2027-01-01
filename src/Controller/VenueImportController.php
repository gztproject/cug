<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Scope;
use App\Entity\Venue;
use App\Entity\VenueImport;
use App\Exchange\Action;
use App\Exchange\Decision;
use App\Exchange\ExchangeReader;
use App\Exchange\ImportPlan;
use App\Exchange\ImportPlanner;
use App\Exchange\ImportResult;
use App\Exchange\InvalidExchangeFile;
use App\Exchange\VenueImporter;
use App\Form\ImportFileType;
use App\Form\ImportKeeperType;
use App\Repository\VenueImportRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Venues from a file of another installation, or from Claude: look at it, then decide. */
final class VenueImportController extends AppController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ExchangeReader $reader,
        private readonly TranslatorInterface $translator,
        private readonly VenueImportRepository $imports,
    ) {
    }

    #[Route('/venues/import', name: 'app_venue_import', methods: ['GET', 'POST'])]
    public function upload(Request $request, #[Target('import.limiter')] RateLimiterFactoryInterface $limiter): Response
    {
        $form = $this->createForm(ImportFileType::class)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $file = $form->get('file')->getData();
            \assert($file instanceof UploadedFile);
            if (!$limiter->create($this->currentUser()->getUserIdentifier())->consume()->isAccepted()) {
                throw new TooManyRequestsHttpException();
            }
            try {
                $content = $file->getContent();
                $this->reader->read($content);

                return $this->redirectToRoute('app_venue_import_preview', ['id' => $this->imports->keepUpload($this->currentUser(), $content)->getId()], Response::HTTP_SEE_OTHER);
            } catch (InvalidExchangeFile $problem) {
                $form->get('file')->addError(new FormError($this->translator->trans($problem->reason, $problem->parameters)));
            }
        }

        return $this->render('venue/import.html.twig', ['form' => $form, 'waiting' => $this->imports->findHandedIn($this->currentUser())]);
    }

    #[Route('/venues/import/{id:import}', name: 'app_venue_import_preview', requirements: ['id' => Requirement::UUID], methods: ['GET', 'POST'])]
    public function preview(Request $request, VenueImport $import, ImportPlanner $planner, VenueImporter $importer): Response
    {
        $this->onlyMine($import);
        $user = $this->currentUser();
        $file = $this->reader->read($import->getContent());
        $scope = $this->defaultScope(everyone: true);
        $form = $this->createForm(ImportKeeperType::class, ['scope' => $scope], ['record' => new Venue($user, $scope)])->handleRequest($request);
        if (!$form->isSubmitted() || !$form->isValid()) {
            return $this->page($import, $form, $planner->plan($file, $user, $scope), $this->decisions($request));
        }
        $chosen = $form->get('scope')->getData();
        \assert($chosen instanceof Scope);
        // The last field of the form. PHP drops what is over its limit without a word.
        if (!$request->request->has('complete')) {
            $form->addError(new FormError($this->translator->trans('import.incomplete')));

            return $this->page($import, $form, $planner->plan($file, $user, $scope), $this->decisions($request));
        }

        // Of a file, what nobody chose is skipped. What Claude handed in would be gone, and nothing would have come of it.
        if (null !== $import->getHandedInBy() && [] === array_filter($this->decisions($request), static fn (Decision $decision): bool => Action::Skip !== $decision->action)) {
            $form->addError(new FormError($this->translator->trans('import.choose_something')));

            return $this->page($import, $form, $planner->plan($file, $user, $scope), $this->decisions($request));
        }

        $result = $importer->import($file, $user, $chosen, fn (): array => $this->decisions($request), $import);
        if (null === $result) {
            $this->addFlash('error', 'import.already_saved');

            return $this->redirectToRoute('app_venue_index', status: Response::HTTP_SEE_OTHER);
        }
        if ([] !== $result->rejected) {
            $form->addError(new FormError($this->translator->trans('import.changed_meanwhile', ['count' => \count($result->rejected)])));

            return $this->page($import, $form, $result->plan, $this->decisions($request), $result->rejected);
        }

        return $this->done($result);
    }

    #[Route('/venues/import/{id:import}/cancel', name: 'app_venue_import_cancel', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
    #[IsCsrfTokenValid(self::ACTION_TOKEN)]
    public function cancel(VenueImport $import): Response
    {
        $this->onlyMine($import);
        $this->entityManager->remove($import);
        $this->entityManager->flush();
        $this->addFlash('success', 'import.cancelled');

        return $this->redirectToRoute($this->imports->countHandedIn($this->currentUser()) > 0 ? 'app_venue_import' : 'app_venue_index', status: Response::HTTP_SEE_OTHER);
    }

    private function onlyMine(VenueImport $import): void
    {
        if (!$import->getUser()->getId()->equals($this->currentUser()->getId())) {
            throw $this->createNotFoundException();
        }
    }

    private function done(ImportResult $result): Response
    {
        $counts = [];
        foreach ([Action::Create, Action::Update, Action::Link] as $action) {
            if ($result->count($action) > 0) {
                $counts[] = $this->translator->trans('import.done_'.$action->value, ['count' => $result->count($action)]);
            }
        }
        $this->addFlash('success', [] === $counts ? 'import.done_nothing' : $this->translator->trans('import.done', ['what' => implode(', ', $counts)]));
        $venues = array_merge(...array_values($result->venues));

        return 1 === \count($venues)
            ? $this->redirectToRoute('app_venue_show', ['id' => $venues[0]->getId()], Response::HTTP_SEE_OTHER)
            : $this->redirectToRoute('app_venue_index', status: Response::HTTP_SEE_OTHER);
    }

    /**
     * Whether they fit is for VenueImporter to say. What can't be read at all is left out, and so skipped.
     *
     * @return array<int, Decision> by the number of the record
     */
    private function decisions(Request $request): array
    {
        $decisions = [];
        foreach ($request->request->all('decisions') as $number => $values) {
            if (!\is_array($values) || !\is_string($choice = $values['choice'] ?? null)) {
                continue;
            }
            $name = strtok($choice, ':') ?: '';
            $venueId = str_contains($choice, ':') ? substr($choice, \strlen($name) + 1) : null;
            $action = Action::tryFrom($name);
            if (null === $action || (null === $venueId) === \in_array($action, [Action::Update, Action::Link], true)) {
                continue;
            }
            $keys = $values['keys'] ?? [];
            $keys = \is_array($keys) && null !== $venueId ? $keys[$venueId] ?? [] : [];
            $decisions[(int) $number] = new Decision(
                $action,
                $venueId,
                array_values(array_filter(\is_array($keys) ? $keys : [], is_string(...))),
                \is_string($values['seen'] ?? null) ? $values['seen'] : '',
            );
        }

        return $decisions;
    }

    /**
     * @param FormInterface<*>     $form
     * @param array<int, Decision> $decisions
     * @param list<int>            $rejected
     */
    private function page(VenueImport $import, FormInterface $form, ImportPlan $plan, array $decisions, array $rejected = []): Response
    {
        return $this->render('venue/import_preview.html.twig', [
            'import' => $import,
            'form' => $form,
            'plan' => $plan,
            'decisions' => $decisions,
            'rejected' => $rejected,
        ]);
    }
}
