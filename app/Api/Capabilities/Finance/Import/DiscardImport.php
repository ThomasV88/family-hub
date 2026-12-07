<?php

namespace App\Api\Capabilities\Finance\Import;

use App\Api\ApiFile;
use App\Models\User;

/** Delete the holder's own draft batch. Anything else (committed, foreign, hidden, unknown) is a 404. Needs the delete grant. */
class DiscardImport extends ImportHandler
{
    public function handle(User $user, array $input): array|ApiFile
    {
        $this->limit($user, 'discard', 20);
        abort_if(! $this->flow->discard($this->view->viewer($user), (string) $input['batch']), 404);

        return [];
    }
}
