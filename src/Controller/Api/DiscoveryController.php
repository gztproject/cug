<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Controller\Api;

use App\Patch\VenueFileReader;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Yaml\Yaml;

/** What an app may read before anybody signs in. */
final class DiscoveryController extends ApiController
{
    /** From the one address that a person types in, an app finds everything else here. */
    #[Route('/.well-known/cug', name: 'api_discovery', methods: ['GET'])]
    public function discovery(
        Request $request,
        #[Autowire(env: 'SITE_NAME')] string $name,
        #[Autowire(env: 'APP_VERSION')] string $version,
        #[Autowire(env: 'int:MAX_UPLOAD_MB')] int $uploadLimit,
    ): JsonResponse {
        $base = $request->getSchemeAndHttpHost().$request->getBaseUrl();

        return $this->answer([
            'name' => $name,
            'version' => $version,
            'api_versions' => ['v1'],
            'api_url' => $base.'/api/v1',
            'openapi_url' => $base.'/api/openapi.json',
            'authorization_endpoint' => $base.'/oauth/authorize',
            'token_endpoint' => $base.'/oauth/token',
            'scopes' => ['library.read', 'library.publish'],
            'max_patch_bytes' => VenueFileReader::MAX_BYTES,
            'max_upload_bytes' => $uploadLimit * 1024 * 1024,
        ]);
    }

    #[Route('/api/openapi.json', name: 'api_openapi', methods: ['GET'])]
    public function openApi(Request $request, #[Autowire('%kernel.project_dir%/config/openapi.yaml')] string $file): JsonResponse
    {
        /** @var array<string, mixed> $document */
        $document = Yaml::parseFile($file);
        $document['servers'] = [['url' => $request->getSchemeAndHttpHost().$request->getBaseUrl()]];

        return $this->answer($document);
    }
}
