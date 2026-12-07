<?php

namespace App\Api\Capabilities\Finance\Import;

use App\Api\ApiFile;
use App\Models\User;

/** A batch as the web review page shows it. A hidden account's batch, another member's draft and an unknown id are one 404. */
class GetImport extends ImportHandler
{
    public function handle(User $user, array $input): array|ApiFile
    {
        return $this->batchOrFail($user, (string) $input['batch']);
    }
}
