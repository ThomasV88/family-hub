<?php

namespace App\Api\Capabilities\Recipes;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Models\User;
use App\Recipes\Import\RecipeImportService;

/** Own import only: cancels an active one, drops a ready draft, hides a failed or cancelled one. */
class DeleteImport implements CapabilityHandler
{
    public function __construct(private readonly RecipeImportService $service) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $this->service->discard($user, (string) $input['import']);

        return [];
    }
}
