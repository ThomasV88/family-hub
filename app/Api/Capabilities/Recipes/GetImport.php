<?php

namespace App\Api\Capabilities\Recipes;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Api\Resources\Recipes\RecipeImportResource;
use App\Models\User;
use App\Recipes\Import\ImportPrefill;
use App\Recipes\Import\ImportReason;
use App\Recipes\Import\RecipeImportQuery as ImportStatusQuery;
use App\Recipes\Queries\RecipeImportQuery;

/** The caller's own import. Another member's id and an unknown id are the same 404. A ready import carries its draft. */
class GetImport implements CapabilityHandler
{
    public function __construct(private readonly ImportStatusQuery $status, private readonly RecipeImportQuery $own) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $id = (string) $input['import'];
        $row = $this->status->statusFor($user, $id);
        abort_if($row === null, 404);

        $draft = null;
        if ($row['status'] === 'ready') {
            $model = $this->own->findOwn($user, $id);
            $draft = $model === null ? null : ImportPrefill::fromPayload($model);
        }

        return ['data' => RecipeImportResource::make([
            'id' => $row['id'],
            'status' => $row['status'],
            'reason' => $row['status'] === 'failed' ? ImportReason::for($row['failureCode']) : null,
            'host' => $row['host'],
            'textCut' => $row['textCut'],
        ], $draft)];
    }
}
