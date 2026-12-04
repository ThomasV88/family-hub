<?php

namespace App\Api\Capabilities\Recipes;

use App\Api\ApiDenied;
use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Models\User;
use App\Recipes\Import\RecipeImportService;

/**
 * Starts the AI import of a recipe page through the same service as the web (SSRF-safe fetch, provider checks, per-member
 * limits). The member must have acknowledged the AI data notice in the app first: it is acknowledged with recipes_acknowledge_import_notice (a separate, audited consent action).
 */
class StartImport implements CapabilityHandler
{
    public function __construct(private readonly RecipeImportService $service) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $result = $this->service->start($user, (string) $input['url']);

        return match ($result->outcome) {
            'started', 'reused' => ['data' => ['outcome' => $result->outcome, 'id' => $result->id]],
            'invalid_url' => throw new ApiDenied('validation_failed', [], ['url.invalid']),
            'notice_required' => throw new ApiDenied('conflict', [], ['ai_notice_required'], ['providers' => $this->service->noticeState($user)['providers']]),
            'limit' => throw new ApiDenied('too_many_requests'),
            default => throw new ApiDenied('conflict', [], ['ai_unavailable']),
        };
    }
}
