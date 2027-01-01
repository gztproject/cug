<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\User;
use App\Enum\CrewRole;
use PHPUnit\Framework\Attributes\TestWith;

/** Who gets to /mcp, and where a token for it doesn't get. */
final class McpSignInTest extends AppTestCase
{
    use ClaudeTrait;

    private User $editor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->restartWith(['MCP_ENABLED' => 'true']);
        $this->editor = $this->user('nina', ['sever' => CrewRole::Editor]);
    }

    public function testThereIsNothingUntilTheInstallationTurnsItOn(): void
    {
        $tokens = $this->connectClaude($this->editor);
        $this->restartWith(['MCP_ENABLED' => 'false']);

        foreach (['/.well-known/oauth-protected-resource/mcp', '/.well-known/oauth-protected-resource', '/.well-known/oauth-authorization-server'] as $path) {
            $this->get($path);
            self::assertResponseStatusCodeSame(404, $path);
        }
        $this->initialize($tokens);
        self::assertResponseStatusCodeSame(404);

        $this->signIn($this->again($this->editor));
        $this->get($this->claudeAuthorizePath());
        self::assertTrue($this->client->getResponse()->isClientError());
        self::assertSelectorNotExists('main form');
        $this->get('/account');
        self::assertSelectorTextNotContains('#devices', 'claude mcp add');
    }

    /** Knowing nothing but the address of the endpoint, as Claude Code does. */
    public function testClaudeFindsTheSignInByItself(): void
    {
        $this->client->request('POST', self::ENDPOINT, server: ['CONTENT_TYPE' => 'application/json'], content: '{}');
        self::assertResponseStatusCodeSame(401);
        $challenge = (string) $this->client->getResponse()->headers->get('WWW-Authenticate');
        self::assertSame('Bearer scope="mcp", resource_metadata="http://localhost/.well-known/oauth-protected-resource/mcp"', $challenge);

        $this->get('/.well-known/oauth-protected-resource/mcp');
        self::assertResponseIsSuccessful();
        self::assertSame(self::ENDPOINT, $this->value('resource'));
        self::assertSame(['http://localhost'], $this->value('authorization_servers'));
        self::assertSame(['mcp'], $this->value('scopes_supported'));

        $this->get('/.well-known/oauth-authorization-server');
        self::assertResponseIsSuccessful();
        self::assertSame('http://localhost', $this->value('issuer'));
        self::assertSame('http://localhost/oauth/authorize', $this->value('authorization_endpoint'));
        self::assertSame('http://localhost/oauth/token', $this->value('token_endpoint'));
        self::assertSame(['S256'], $this->value('code_challenge_methods_supported'));
        self::assertSame(['none'], $this->value('token_endpoint_auth_methods_supported'));

        $this->signIn($this->editor);
        $page = $this->get($this->claudeAuthorizePath());
        self::assertSelectorTextSame('h1', 'Naj Claude Code dostopa do CUG?');
        self::assertCount(1, $page->filter('main li'));
        self::assertSelectorTextContains('main', 'Anthropic');
        self::assertStringContainsString("form-action 'self' http://localhost:8512;", $this->client->getResponse()->headers->get('Content-Security-Policy').';');

        $tokens = $this->connectClaude($this->editor);
        self::assertResponseIsSuccessful();
        $answer = $this->initialize($tokens);
        self::assertResponseIsSuccessful();
        self::assertSame('CUG', self::in($answer, 'result.serverInfo.name'));
        self::assertStringContainsString('hand_in_venue', self::textIn($answer, 'result.instructions'));
    }

    public function testItIsAmongTheConnectedDevicesAndCanBeCutOff(): void
    {
        $tokens = $this->connectClaude($this->editor);
        $this->tool($tokens, 'search_venues');

        $this->signIn($this->again($this->editor));
        $this->get('/account');
        self::assertSelectorTextContains('#devices .row-title', 'Claude Code');
        self::assertSelectorTextContains('#devices', self::ENDPOINT);
        $this->client->submitForm('Odklopi');
        $this->client->getCookieJar()->clear();

        $this->initialize($tokens);
        self::assertResponseStatusCodeSame(401);
        self::assertStringContainsString('error="invalid_token"', (string) $this->client->getResponse()->headers->get('WWW-Authenticate'));
        $this->token(['client_id' => 'claude-code', 'grant_type' => 'refresh_token', 'refresh_token' => $tokens['refresh_token']]);
        self::assertTrue($this->client->getResponse()->isClientError());
    }

    public function testClaudeOnTheWebHasAClientOfItsOwn(): void
    {
        $tokens = $this->connectClaude($this->editor, ['client_id' => 'claude', 'redirect_uri' => 'https://claude.ai/api/mcp/auth_callback']);
        self::assertResponseIsSuccessful();

        $this->initialize($tokens);
        self::assertResponseIsSuccessful();
        self::assertSame(['Claude'], $this->column('SELECT app FROM connected_device'));
    }

    /**
     * The first three would bring a token for this server to another one. See App\Mcp\RequireResourceListener.
     *
     * @param array<string, ?string> $changes
     */
    #[TestWith([['resource' => null]])]
    #[TestWith([['resource' => 'https://drugje.example.org/mcp']])]
    #[TestWith([['resource' => 'http://localhost/mcp/drugje']])]
    #[TestWith([['redirect_uri' => 'http://localhost:8513/callback']])]
    #[TestWith([['redirect_uri' => 'https://claude.ai/api/mcp/auth_callback']])]
    #[TestWith([['code_challenge_method' => 'plain']])]
    #[TestWith([['code_challenge' => null]])]
    // The phone app's client.
    #[TestWith([['client_id' => 'unbound512', 'redirect_uri' => self::CALLBACK]])]
    #[TestWith([['client_id' => 'unbound512', 'redirect_uri' => self::CALLBACK, 'scope' => 'library.read mcp']])]
    public function testAWrongRequestIsNotEvenAsked(array $changes): void
    {
        $this->signIn($this->editor);
        $this->get($this->claudeAuthorizePath($changes));

        self::assertTrue($this->client->getResponse()->isClientError());
        self::assertSelectorNotExists('main form');
        self::assertSame(0, $this->rows('oauth2_authorization_code'));
    }

    public function testClaudeGetsNoRightToTheApi(): void
    {
        $this->signIn($this->editor);
        $this->get($this->claudeAuthorizePath(['scope' => 'library.read', 'resource' => null]));
        $this->client->submitForm('Dovoli');
        parse_str((string) parse_url((string) $this->client->getResponse()->headers->get('Location'), \PHP_URL_QUERY), $answer);
        $this->token(['client_id' => 'claude-code', 'grant_type' => 'authorization_code', 'code' => \is_string($answer['code'] ?? null) ? $answer['code'] : '', 'redirect_uri' => self::CLAUDE_CODE, 'code_verifier' => self::VERIFIER]);

        self::assertTrue($this->client->getResponse()->isClientError());
        self::assertSame(0, $this->rows('device_token'));
    }

    public function testATokenOpensOnlyWhatItIsFor(): void
    {
        $phone = $this->connect($this->editor);
        $claude = $this->connectClaude($this->editor);

        foreach (['/me', '/venues', '/shows'] as $path) {
            self::assertSame(403, $this->api($claude, $path), $path);
            self::assertStringEndsWith('insufficient-scope', $this->text('type'));
            self::assertSame(200, $this->api($phone, $path), $path);
        }
        self::assertSame(403, $this->api($claude, '/venues', 'POST', ['name' => 'Podtaknjeno']));

        $this->initialize($phone);
        self::assertResponseStatusCodeSame(403);
        self::assertStringStartsWith('Bearer error="insufficient_scope", scope="mcp", resource_metadata="', (string) $this->client->getResponse()->headers->get('WWW-Authenticate'));
        self::assertSame(0, $this->rows('venue'));
    }

    /** What an app with only one of the two rights could do before, it still can. */
    #[TestWith(['library.read'])]
    #[TestWith(['library.publish'])]
    public function testEitherRightOfThePhoneAppOpensItsOwnAccount(string $scope): void
    {
        self::assertSame(200, $this->api($this->connect($this->editor, $scope), '/me'));
    }

    public function testASessionOfTheSiteIsNoToken(): void
    {
        $this->signIn($this->editor);
        // From here on only the cookie knows who it is, as in a browser.
        $this->get('/account');
        self::assertResponseIsSuccessful();
        $this->client->request('POST', self::ENDPOINT, server: ['CONTENT_TYPE' => 'application/json'], content: '{}');

        self::assertResponseStatusCodeSame(401);
    }

    public function testBehindAProxyItAnswersUnderItsOwnNameAndOnlyEncrypted(): void
    {
        $tokens = $this->connectClaude($this->editor);
        $hello = ['protocolVersion' => '2025-11-25', 'capabilities' => new \stdClass(), 'clientInfo' => ['name' => 'preizkus', 'version' => '1']];
        $send = function (array $server) use ($tokens, $hello): int {
            $this->session = null;
            $this->client->request('POST', '/mcp', server: ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json, text/event-stream', 'HTTP_AUTHORIZATION' => 'Bearer '.$tokens['access_token'], ...$server], content: json_encode(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => $hello], \JSON_THROW_ON_ERROR));

            return $this->client->getResponse()->getStatusCode();
        };

        self::assertSame(403, $send(['HTTP_HOST' => 'cug.example.org']));
        self::assertStringContainsString('https-required', (string) $this->client->getResponse()->getContent());
        self::assertSame(200, $send(['HTTP_HOST' => 'cug.example.org', 'HTTPS' => 'on']));
        self::assertSame(200, $send(['HTTP_HOST' => 'cug.example.org', 'HTTPS' => 'on', 'HTTP_ORIGIN' => 'https://cug.example.org']));
        self::assertSame(403, $send(['HTTP_HOST' => 'cug.example.org', 'HTTPS' => 'on', 'HTTP_ORIGIN' => 'https://drugje.example.org']));

        $this->client->request('GET', '/.well-known/oauth-protected-resource/mcp', server: ['HTTP_HOST' => 'cug.example.org', 'HTTPS' => 'on']);
        self::assertSame('https://cug.example.org/mcp', $this->value('resource'));
    }

    public function testSomebodyWithoutACrewOrWithoutAnAccountGetsNothing(): void
    {
        $tokens = $this->connectClaude($this->editor);
        $this->db()->executeStatement('DELETE FROM crew_membership');
        $this->initialize($tokens);
        self::assertResponseStatusCodeSame(403);
        self::assertStringEndsWith('no-crew', $this->text('type'));

        $this->db()->executeStatement('UPDATE app_user SET active = FALSE');
        $this->initialize($tokens);
        self::assertResponseStatusCodeSame(401);
    }
}
