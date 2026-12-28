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
    public function __construct(private readonly Search $search)
    {
    }

    #[Route('/search', name: 'app_search', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $query = $this->query($request);

        return $this->render('search/index.html.twig', [
            'query' => $query,
            'results' => $this->search->find($query, $this->currentUser()),
            'limit' => Search::LIMIT,
        ]);
    }

    /** What opens under the search field while somebody types, see assets/controllers/search_controller.js. */
    #[Route('/search/suggestions', name: 'app_search_suggestions', methods: ['GET'])]
    public function suggestions(Request $request): Response
    {
        $query = $this->query($request);

        return $this->render('search/suggestions.html.twig', ['query' => $query, 'results' => $this->search->suggest($query, $this->currentUser())]);
    }

    private function query(Request $request): string
    {
        return mb_substr(trim($request->query->getString('q')), 0, 200);
    }
}
