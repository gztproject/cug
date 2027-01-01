<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\User;

/**
 * Does what Claude does: finds the sign-in, signs in and calls tools.
 *
 * @phpstan-import-type Tokens from AppClientTrait
 */
trait ClaudeTrait
{
    use AppClientTrait;

    protected const string CLAUDE_CODE = 'http://localhost:8512/callback';
    protected const string ENDPOINT = 'http://localhost/mcp';

    private ?string $session = null;

    /** @param array<string, ?string> $changes */
    protected function claudeAuthorizePath(array $changes = []): string
    {
        return $this->authorizePath(['client_id' => 'claude-code', 'redirect_uri' => self::CLAUDE_CODE, 'scope' => 'mcp', 'resource' => self::ENDPOINT, ...$changes]);
    }

    /**
     * @param array<string, ?string> $changes to the request for a code
     *
     * @return Tokens
     */
    protected function connectClaude(User $user, array $changes = []): array
    {
        $this->signIn($user);
        $this->get($this->claudeAuthorizePath($changes));
        $this->client->submitForm('Dovoli');
        parse_str((string) parse_url((string) $this->client->getResponse()->headers->get('Location'), \PHP_URL_QUERY), $answer);
        self::assertIsString($answer['code'] ?? null);
        $this->client->getCookieJar()->clear();
        $this->session = null;

        return $this->token(['client_id' => $changes['client_id'] ?? 'claude-code', 'grant_type' => 'authorization_code', 'code' => $answer['code'], 'redirect_uri' => $changes['redirect_uri'] ?? self::CLAUDE_CODE, 'code_verifier' => self::VERIFIER]);
    }

    /**
     * One message of the protocol, sent the way that clients from before 2026-07-28 do.
     *
     * @param array{access_token: string, ...} $tokens
     * @param array<string, mixed>             $params
     * @param array<string, string>            $server
     *
     * @return array<mixed> the whole answer
     */
    protected function rpc(array $tokens, string $method, array $params = [], array $server = []): array
    {
        $this->client->request('POST', self::ENDPOINT, server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json, text/event-stream',
            'HTTP_AUTHORIZATION' => 'Bearer '.$tokens['access_token'],
            ...(null === $this->session ? [] : ['HTTP_MCP_SESSION_ID' => $this->session]),
            ...$server,
        ], content: json_encode(['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => [] === $params ? new \stdClass() : $params], \JSON_THROW_ON_ERROR));
        $this->session = $this->client->getResponse()->headers->get('Mcp-Session-Id') ?? $this->session;
        $answer = json_decode((string) $this->client->getResponse()->getContent(), true);

        return \is_array($answer) ? $answer : [];
    }

    /**
     * @param array{access_token: string, ...} $tokens
     *
     * @return array<mixed>
     */
    protected function initialize(array $tokens): array
    {
        $this->session = null;

        return $this->rpc($tokens, 'initialize', ['protocolVersion' => '2025-11-25', 'capabilities' => new \stdClass(), 'clientInfo' => ['name' => 'preizkus', 'version' => '1']]);
    }

    /**
     * @param array{access_token: string, ...} $tokens
     * @param array<string, mixed>             $arguments
     *
     * @return array<mixed> what the tool answered, or its words under "refused"
     */
    protected function tool(array $tokens, string $name, array $arguments = []): array
    {
        if (null === $this->session) {
            $this->initialize($tokens);
        }
        $answer = $this->rpc($tokens, 'tools/call', ['name' => $name, 'arguments' => [] === $arguments ? new \stdClass() : $arguments]);
        self::assertResponseIsSuccessful();
        if (isset($answer['error'])) {
            return ['refused' => self::find($answer, ['error', 'message'])];
        }
        $text = self::find($answer, ['result', 'content', '0', 'text']);
        self::assertIsString($text);
        if (true === self::find($answer, ['result', 'isError'])) {
            return ['refused' => $text];
        }
        $data = json_decode($text, true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($data);

        return $data;
    }

    /** @param array<mixed> $answer */
    protected static function in(array $answer, string $path): mixed
    {
        return self::find($answer, explode('.', $path));
    }

    /** @param array<mixed> $answer */
    protected static function textIn(array $answer, string $path): string
    {
        $value = self::in($answer, $path);
        self::assertIsString($value, $path);

        return $value;
    }
}
