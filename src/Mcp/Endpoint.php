<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Mcp;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/** Where Claude connects, and what its token has to say. */
final readonly class Endpoint
{
    /** A token with this scope is meant for this address and opens no other. */
    public const string SCOPE = 'mcp';

    public function __construct(
        private UrlGeneratorInterface $urls,
        #[Autowire(env: 'bool:MCP_ENABLED')]
        public bool $enabled,
    ) {
    }

    public static function isAsked(Request $request): bool
    {
        return '/mcp' === $request->getPathInfo();
    }

    /** As somebody types it into Claude. The sign-in compares it letter by letter. */
    public function address(): string
    {
        return $this->urls->generate('app_mcp', referenceType: UrlGeneratorInterface::ABSOLUTE_URL);
    }

    /** Where RFC 9728 puts what a client has to know before it signs in. */
    public function metadataAddress(): string
    {
        return $this->urls->generate('app_mcp_resource', ['path' => '/mcp'], UrlGeneratorInterface::ABSOLUTE_URL);
    }
}
