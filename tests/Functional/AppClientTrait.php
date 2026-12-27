<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\User;
use League\OpenAPIValidation\PSR7\OperationAddress;
use League\OpenAPIValidation\PSR7\ResponseValidator;
use League\OpenAPIValidation\PSR7\ValidatorBuilder;
use Nyholm\Psr7\Response as Psr7Response;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Yaml\Yaml;

/**
 * Does what the phone app does. Every answer is compared with config/openapi.yaml.
 *
 * @phpstan-type Tokens array{access_token: string, refresh_token: string, token_type: string, expires_in: int}
 */
trait AppClientTrait
{
    protected const string CALLBACK = 'si.gzt.unbound512:/oauth/callback';
    protected const string VERIFIER = 'izmisljen-preizkusni-niz-ki-je-dovolj-dolg-0123456789';

    private static ?ResponseValidator $contract = null;

    /** @var list<string> the addresses it describes */
    private static array $described = [];

    /** @param array<string, ?string> $changes */
    protected function authorizePath(array $changes = []): string
    {
        return '/oauth/authorize?'.http_build_query([...[
            'response_type' => 'code',
            'client_id' => 'unbound512',
            'redirect_uri' => self::CALLBACK,
            'scope' => 'library.read library.publish',
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', self::VERIFIER, true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
        ], ...$changes]);
    }

    protected function code(User $user, string $scope = 'library.read library.publish'): string
    {
        $this->signIn($user);
        $this->get($this->authorizePath(['scope' => $scope]));
        $this->client->submitForm('Dovoli');
        parse_str((string) parse_url((string) $this->client->getResponse()->headers->get('Location'), \PHP_URL_QUERY), $answer);
        self::assertIsString($answer['code'] ?? null);
        $this->client->getCookieJar()->clear();

        return $answer['code'];
    }

    /**
     * @param array<string, string> $fields
     *
     * @return Tokens empty ones when it was refused
     */
    protected function token(array $fields): array
    {
        $this->client->request('POST', '/oauth/token', ['client_id' => 'unbound512', ...$fields]);
        $answer = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertIsArray($answer);
        $text = static fn (string $key): string => \is_string($answer[$key] ?? null) ? $answer[$key] : '';

        return [
            'access_token' => $text('access_token'),
            'refresh_token' => $text('refresh_token'),
            'token_type' => $text('token_type'),
            'expires_in' => \is_int($answer['expires_in'] ?? null) ? $answer['expires_in'] : 0,
        ];
    }

    /** @return Tokens */
    protected function connect(User $user, string $scope = 'library.read library.publish'): array
    {
        $tokens = $this->token(['grant_type' => 'authorization_code', 'code' => $this->code($user, $scope), 'redirect_uri' => self::CALLBACK, 'code_verifier' => self::VERIFIER]);
        self::assertResponseIsSuccessful();

        return $tokens;
    }

    /**
     * @param Tokens $tokens
     *
     * @return Tokens
     */
    protected function renew(array $tokens): array
    {
        return $this->token(['grant_type' => 'refresh_token', 'refresh_token' => $tokens['refresh_token']]);
    }

    /** Lets time pass for everything that is known about connected devices. */
    protected function pass(string $time): void
    {
        $this->em()->clear();
        $this->db()->executeStatement('UPDATE connected_device SET connected_at = connected_at - CAST(:time AS interval), last_used_at = last_used_at - CAST(:time AS interval)', ['time' => $time]);
        $this->db()->executeStatement('UPDATE device_token SET issued_at = issued_at - CAST(:time AS interval), confirmed_at = confirmed_at - CAST(:time AS interval), replaced_at = replaced_at - CAST(:time AS interval)', ['time' => $time]);
    }

    /**
     * @param Tokens                      $tokens
     * @param array<string, mixed>|null   $json
     * @param array<string, string>       $fields
     * @param array<string, UploadedFile> $files
     * @param array<string, string>       $headers
     */
    protected function api(array $tokens, string $path, string $method = 'GET', ?array $json = null, array $fields = [], array $files = [], array $headers = []): int
    {
        // The test browser would ask for English.
        $server = ['HTTP_AUTHORIZATION' => 'Bearer '.$tokens['access_token'], 'HTTP_ACCEPT_LANGUAGE' => 'sl'];
        foreach ($headers as $name => $value) {
            $server['HTTP_'.strtoupper(str_replace('-', '_', $name))] = $value;
        }
        if (null !== $json) {
            $server['CONTENT_TYPE'] = 'application/json';
        }
        $this->client->request($method, '/api/v1'.$path, $fields, $files, $server, null === $json ? null : json_encode($json, \JSON_THROW_ON_ERROR));
        $this->assertContract('/api/v1'.$path, $method);

        return $this->client->getResponse()->getStatusCode();
    }

    /** A value in the last answer: value('patches.0.name'), or one of each with value('items.*.name'). */
    protected function value(string $path): mixed
    {
        $value = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);

        return self::find($value, explode('.', $path));
    }

    protected function text(string $path): string
    {
        $value = $this->value($path);
        self::assertIsString($value, $path);

        return $value;
    }

    protected function assertContract(string $path, string $method): void
    {
        $path = (string) parse_url($path, \PHP_URL_PATH);
        $response = $this->client->getInternalResponse();
        if (null === self::$contract) {
            /** @var array{paths: array<string, mixed>} $document */
            $document = Yaml::parseFile(\dirname(__DIR__, 2).'/config/openapi.yaml');
            self::$described = array_keys($document['paths']);
            self::$contract = new ValidatorBuilder()->fromJson(json_encode(self::strict($document), \JSON_THROW_ON_ERROR))->getResponseValidator();
        }
        foreach (self::$described as $template) {
            if (1 === preg_match('~^'.preg_replace('/\\\\\{\w+\\\\\}/', '[^/]+', preg_quote($template, '~')).'$~D', $path)) {
                self::$contract->validate(new OperationAddress($template, strtolower($method)), new Psr7Response($response->getStatusCode(), $response->getHeaders(), $response->getContent()));
                $this->addToAssertionCount(1);

                return;
            }
        }
        self::fail($path.' is not in config/openapi.yaml.');
    }

    /** @param list<string> $path */
    private static function find(mixed $value, array $path): mixed
    {
        $key = array_shift($path);
        if (null === $key) {
            return $value;
        }
        self::assertIsArray($value, $key);
        if ('*' === $key) {
            return array_map(static fn (mixed $each): mixed => self::find($each, $path), $value);
        }
        self::assertArrayHasKey($key, $value);

        return self::find($value[$key], $path);
    }

    /** Apps ignore a field that isn't described. The tests don't. */
    private static function strict(mixed $schema): mixed
    {
        if (!\is_array($schema)) {
            return $schema;
        }
        $schema = array_map(self::strict(...), $schema);
        if ('object' === ($schema['type'] ?? null) && isset($schema['properties'])) {
            $schema['additionalProperties'] = false;
        }

        return $schema;
    }
}
