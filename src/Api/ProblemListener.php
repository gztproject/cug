<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Api;

use App\Mcp\Endpoint;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Everything that goes wrong under /api/ is answered the same way, wherever it went wrong. So is a call to /mcp that got no further than the door. */
final readonly class ProblemListener
{
    private const array TYPES = [
        400 => 'bad-request',
        401 => 'unauthorized',
        403 => 'forbidden',
        404 => 'not-found',
        405 => 'method-not-allowed',
    ];

    public function __construct(private TranslatorInterface $translator)
    {
    }

    /** After the log has seen it, before Symfony makes a page of it. */
    #[AsEventListener(priority: -100)]
    public function onException(ExceptionEvent $event): void
    {
        if (!self::isApi($event->getRequest())) {
            return;
        }
        $exception = $event->getThrowable();
        if ($exception instanceof Problem) {
            $event->setResponse($this->answer($exception->getStatusCode(), $exception->type, $exception->detail, $exception->parameters, $exception->members));

            return;
        }
        $status = $exception instanceof HttpExceptionInterface ? $exception->getStatusCode() : 500;
        /** @var array<string, mixed> $headers */
        $headers = $exception instanceof HttpExceptionInterface ? $exception->getHeaders() : [];
        $denied = $exception->getPrevious();
        if ($denied instanceof AccessDeniedException && [] !== preg_grep('/^ROLE_OAUTH2_/', array_filter($denied->getAttributes(), \is_string(...)))) {
            $event->setResponse($this->answer(403, 'insufficient-scope', 'api.insufficient_scope'));

            return;
        }
        $event->setResponse($this->standard($status, $headers));
    }

    /** What the firewall answers by itself is plain text. */
    #[AsEventListener(priority: 10)]
    public function onResponse(ResponseEvent $event): void
    {
        $response = $event->getResponse();
        // Once inside, the protocol has errors of its own.
        if (Endpoint::isAsked($event->getRequest()) && 'application/json' === $response->headers->get('Content-Type')) {
            return;
        }
        if (self::isApi($event->getRequest()) && $response->getStatusCode() >= 400 && 'application/problem+json' !== $response->headers->get('Content-Type')) {
            $headers = $response->headers->has('WWW-Authenticate') ? ['WWW-Authenticate' => $response->headers->get('WWW-Authenticate')] : [];
            $event->setResponse($this->standard($response->getStatusCode(), $headers));
        }
    }

    private static function isApi(Request $request): bool
    {
        return str_starts_with($request->getPathInfo(), '/api/') || '/.well-known/cug' === $request->getPathInfo() || Endpoint::isAsked($request);
    }

    /** @param array<string, mixed> $headers */
    private function standard(int $status, array $headers): JsonResponse
    {
        $type = self::TYPES[$status] ?? ($status < 500 ? 'refused' : 'server-error');
        $answer = $this->answer($status, $type, 'api.'.str_replace('-', '_', $type));
        foreach ($headers as $name => $value) {
            if (\is_string($value)) {
                $answer->headers->set($name, $value);
            }
        }

        return $answer;
    }

    /**
     * @param array<string, int|string|null> $parameters
     * @param array<string, mixed>           $members
     */
    private function answer(int $status, string $type, string $detail, array $parameters = [], array $members = []): JsonResponse
    {
        return new JsonResponse([
            'type' => Problem::TYPE.$type,
            'title' => ucfirst(str_replace('-', ' ', $type)),
            'status' => $status,
            'detail' => $this->translator->trans($detail, $parameters),
            ...$members,
        ], $status, ['Content-Type' => 'application/problem+json'])->setEncodingOptions(\JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES);
    }
}
