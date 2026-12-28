<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Controller;

use App\GdtfShare\GdtfShare;
use App\GdtfShare\GdtfShareProblem;
use App\GdtfShare\SavedAccount;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\Cookie;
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
    public function __construct(private readonly GdtfShare $library, private readonly SavedAccount $account)
    {
    }

    #[Route('/fixtures/library', name: 'app_library', methods: ['GET'])]
    public function search(Request $request, #[MapQueryParameter] string $q = ''): JsonResponse
    {
        $this->mustBeOn();
        $user = $this->currentUser();

        return $this->answer(['open' => $this->library->isOpen($user), 'saved' => null !== $this->account->read($request, $user), 'fixtures' => $this->library->search($user, $q)]);
    }

    /** With the name and password that are sent, or with "saved" those from last time. */
    #[Route('/fixtures/library', name: 'app_library_open', methods: ['POST'])]
    #[IsCsrfTokenValid(self::ACTION_TOKEN, tokenKey: 'X-Token', tokenSource: IsCsrfTokenValid::SOURCE_HEADER)]
    public function open(Request $request, TranslatorInterface $translator, #[Target('library.limiter')] RateLimiterFactoryInterface $limiter): JsonResponse
    {
        $this->mustBeOn();
        $user = $this->currentUser();
        $isSaved = $request->request->getBoolean('saved');
        [$name, $password] = $isSaved ? $this->account->read($request, $user) ?? ['', ''] : [trim($request->request->getString('user')), $request->request->getString('password')];
        try {
            if ('' === $name || '' === $password) {
                throw new GdtfShareProblem($isSaved ? 'library.saved_unreadable' : 'library.refused');
            }
            // Nobody should try out other people's passwords from here.
            if (!$limiter->create($user->getId()->toRfc4122())->consume()->isAccepted()) {
                throw new GdtfShareProblem('library.too_often');
            }
            $this->library->open($user, $name, $password);
        } catch (GdtfShareProblem $problem) {
            $answer = $this->answer(['message' => $translator->trans($problem->reason)], Response::HTTP_UNPROCESSABLE_ENTITY);

            // Changed over there. It stays when they only can't be reached.
            return $isSaved && \in_array($problem->reason, ['library.refused', 'library.saved_unreadable'], true) ? $this->forget($answer) : $answer;
        }
        $answer = $this->answer(['open' => true]);
        if ($isSaved || $request->request->getBoolean('save')) {
            // Also when it was used, so that it lasts from the last time.
            $answer->headers->setCookie($this->account->save($request, $user, $name, $password));

            return $answer;
        }

        // Whoever signs in without the tick doesn't want an older one kept either.
        return $this->forget($answer);
    }

    #[Route('/fixtures/library/close', name: 'app_library_close', methods: ['POST'])]
    #[IsCsrfTokenValid(self::ACTION_TOKEN, tokenKey: 'X-Token', tokenSource: IsCsrfTokenValid::SOURCE_HEADER)]
    public function close(): JsonResponse
    {
        $this->library->close($this->currentUser());

        return $this->forget($this->answer(['open' => false]));
    }

    private function forget(JsonResponse $answer): JsonResponse
    {
        $answer->headers->clearCookie(SavedAccount::COOKIE, SavedAccount::PATH, httpOnly: true, sameSite: Cookie::SAMESITE_STRICT);

        return $answer;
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
