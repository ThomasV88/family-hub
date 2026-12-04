<?php

namespace App\Api\Capabilities\Recipes;

use App\Api\ApiDenied;
use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Api\ConsentAudit;
use App\Models\User;
use App\Recipes\Import\RecipeImportService;

/**
 * SENSITIVE consent action: acknowledges the AI import notice for the holder with the web's rule (the shown provider
 * set must equal the enabled set). Audited as a consent event in the same transaction, before the change.
 */
class AcknowledgeImportNotice implements CapabilityHandler
{
    public function __construct(private readonly RecipeImportService $service, private readonly ConsentAudit $consent) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $providers = array_values(array_map('strval', (array) $input['providers']));
        $stored = $this->consent->within($user, 'recipes_ai_notice', null, 'ack', fn () => $this->service->acknowledge($user, $providers));

        if ($stored === false) {
            throw new ApiDenied('conflict', [], ['notice_changed'], ['providers' => $this->service->noticeState($user)['providers']]);
        }

        return [];
    }
}
