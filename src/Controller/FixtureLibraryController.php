<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Controller;

use App\GdtfShare\GdtfShare;
use App\GdtfShare\GdtfShareProblem;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Finds a fixture on GDTF Share for the patch editor, see assets/controllers/library_controller.js. */
final class FixtureLibraryController extends AppController
{
    public function __construct(private readonly GdtfShare $library)
    {
    }

    #[Route('/fixtures/library', name: 'app_library', methods: ['GET'])]
    public function search(#[MapQueryParameter] string $q = ''): JsonResponse
    {
        $this->mustBeOn();

        return $this->answer(['open' => $this->library->isOpen($this->currentUser()), 'fixtures' => $this->library->search($this->currentUser(), $q)]);
    }

    #[Route('/fixtures/library', name: 'app_library_open', methods: ['POST'])]
    #[IsCsrfTokenValid(self::ACTION_TOKEN, tokenKey: 'X-Token', tokenSource: IsCsrfTokenValid::SOURCE_HEADER)]
    public function open(Request $request, TranslatorInterface $translator, #[Target('library.limiter')] RateLimiterFactoryInterface $limiter): JsonResponse
    {
        $this->mustBeOn();
        $name = trim($request->request->getString('user'));
        $password = $request->request->getString('password');
        try {
            if ('' === $name || '' === $password) {
                throw new GdtfShareProblem('library.refused');
            }
            // Nobody should try out other people's passwords from here.
            if (!$limiter->create($this->currentUser()->getId()->toRfc4122())->consume()->isAccepted()) {
                throw new GdtfShareProblem('library.too_often');
            }
            $this->library->open($this->currentUser(), $name, $password);
        } catch (GdtfShareProblem $problem) {
            return $this->answer(['message' => $translator->trans($problem->reason)], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return $this->answer(['open' => true]);
    }

    #[Route('/fixtures/library/close', name: 'app_library_close', methods: ['POST'])]
    #[IsCsrfTokenValid(self::ACTION_TOKEN, tokenKey: 'X-Token', tokenSource: IsCsrfTokenValid::SOURCE_HEADER)]
    public function close(): JsonResponse
    {
        $this->library->close($this->currentUser());

        return $this->answer(['open' => false]);
    }

    private function mustBeOn(): void
    {
        if (!$this->library->enabled) {
            throw $this->createNotFoundException();
        }
    }

    /** @param array<string, mixed> $data */
    private function answer(array $data, int $status = Response::HTTP_OK): JsonResponse
    {
        return $this->json($data, $status, ['Cache-Control' => 'no-store']);
    }
}
