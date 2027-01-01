<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Controller;

use App\Mcp\Endpoint;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * How Claude finds the sign-in, before anybody has signed in.
 *
 * The OAuth bundle has an address like the second one, but it insists on https, also on the developer's
 * own computer, and lists all of its ways to sign in, also those that are turned off here.
 */
#[Route(condition: "env('bool:MCP_ENABLED')", methods: ['GET'])]
final class McpMetadataController extends AppController
{
    /** RFC 9728. Clients ask with the path of the endpoint behind it first, then without. */
    #[Route('/.well-known/oauth-protected-resource{path}', name: 'app_mcp_resource', requirements: ['path' => '(/mcp)?'], defaults: ['path' => ''])]
    public function resource(Request $request, Endpoint $endpoint): JsonResponse
    {
        return $this->answer([
            'resource' => $endpoint->address(),
            'resource_name' => 'CUG',
            'authorization_servers' => [self::issuer($request)],
            'scopes_supported' => [Endpoint::SCOPE],
            'bearer_methods_supported' => ['header'],
        ]);
    }

    /** RFC 8414. */
    #[Route('/.well-known/oauth-authorization-server', name: 'app_mcp_sign_in')]
    public function signIn(Request $request): JsonResponse
    {
        return $this->answer([
            'issuer' => self::issuer($request),
            'authorization_endpoint' => $this->generateUrl('oauth2_authorize', referenceType: UrlGeneratorInterface::ABSOLUTE_URL),
            'token_endpoint' => $this->generateUrl('oauth2_token', referenceType: UrlGeneratorInterface::ABSOLUTE_URL),
            'scopes_supported' => [Endpoint::SCOPE],
            'response_types_supported' => ['code'],
            'grant_types_supported' => ['authorization_code', 'refresh_token'],
            'code_challenge_methods_supported' => ['S256'],
            // The clients are public ones, see the migration that adds them.
            'token_endpoint_auth_methods_supported' => ['none'],
        ]);
    }

    private static function issuer(Request $request): string
    {
        return $request->getSchemeAndHttpHost().$request->getBaseUrl();
    }

    /** @param array<string, mixed> $data */
    private function answer(array $data): JsonResponse
    {
        return new JsonResponse()->setEncodingOptions(\JSON_UNESCAPED_SLASHES)->setData($data);
    }
}
