<?php

namespace App\Api\Capabilities\Recipes;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Models\User;
use App\Recipes\Import\RecipeImportService;

/** Own import only: queued ones stop at once, a running one is asked to stop, a finished one stays as it is. */
class CancelImport implements CapabilityHandler
{
    public function __construct(private readonly RecipeImportService $service) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $this->service->cancel($user, (string) $input['import']);

        return [];
    }
}
