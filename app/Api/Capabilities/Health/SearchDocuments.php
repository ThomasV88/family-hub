<?php

namespace App\Api\Capabilities\Health;

use App\Api\ApiDenied;
use App\Api\ApiFile;
use App\Api\Resources\Health\SearchHitResource;
use App\Medical\Documents\Text\SearchTerms;
use App\Medical\Queries\DocumentSearchQuery;
use App\Models\User;

/**
 * Search by recognised text and title among the documents the holder may open. Only visible people's documents can
 * match, and the answer never says whether a hidden one did. No q (or no usable term) is an empty answer.
 */
class SearchDocuments extends DocumentHandler
{
    public function handle(User $user, array $input): array|ApiFile
    {
        $viewer = $this->view->viewer($user);
        $q = (string) ($input['q'] ?? '');
        if (! mb_check_encoding($q, 'UTF-8')) {
            throw new ApiDenied('validation_failed', [], ['q.invalid']);
        }
        $page = (int) ($input['page'] ?? 1);
        $terms = SearchTerms::parse($q);
        $dropped = SearchTerms::dropped($q);
        if ($terms === []) {
            return ['data' => [], 'has_more' => false, 'page' => $page, 'dropped' => $dropped];
        }
        $person = isset($input['person']) && is_string($input['person']) ? $input['person'] : null;
        $result = app(DocumentSearchQuery::class)->search($viewer, $terms, $person, $page);

        return [
            'data' => array_map(fn (array $hit) => SearchHitResource::make($hit), $result['items']),
            'has_more' => $result['hasMore'],
            'page' => $page,
            'dropped' => $dropped,
        ];
    }
}
