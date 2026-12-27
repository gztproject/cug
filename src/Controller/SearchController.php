<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Controller;

use App\Search\Search;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class SearchController extends AppController
{
    #[Route('/search', name: 'app_search', methods: ['GET'])]
    public function __invoke(Request $request, Search $search): Response
    {
        $query = mb_substr(trim($request->query->getString('q')), 0, 200);

        return $this->render('search/index.html.twig', [
            'query' => $query,
            'results' => $search->find($query, $this->currentUser()),
            'limit' => Search::LIMIT,
        ]);
    }
}
