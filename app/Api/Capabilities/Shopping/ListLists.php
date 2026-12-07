<?php

namespace App\Api\Capabilities\Shopping;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Api\Resources\Shopping\ListResource;
use App\Models\User;
use App\Shopping\Queries\ListPayload;

/** The same open and archive tabs as the Shopping overview (ListPayload::index). */
class ListLists implements CapabilityHandler
{
    public function __construct(private readonly ListPayload $payload) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $tab = ($input['tab'] ?? 'open') === 'archive' ? 'archive' : 'open';
        $props = $this->payload->index($user, $tab, (int) ($input['page'] ?? 1));
        $archive = $props['archive'];

        return [
            'tab' => $tab,
            'data' => $tab === 'archive'
                ? array_map(fn (array $r) => ListResource::archived($r), $archive['data'])
                : array_map(fn (array $r) => ListResource::summary($r), $props['lists']),
            'page' => $tab === 'archive'
                ? ['current' => $archive['currentPage'], 'last' => $archive['lastPage'], 'per_page' => $archive['perPage'], 'total' => $archive['total']]
                : null,
            'counts' => $props['counts'],
        ];
    }
}
