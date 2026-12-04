<?php

namespace App\Api\Capabilities\Finance\Import;

use App\Api\ApiFile;
use App\Models\User;

/** Undo a committed batch as the web does (imported rows removed, edited ones kept). A draft or hidden batch is 404; an undone batch is a no-op. Needs the delete grant. */
class UndoImport extends ImportHandler
{
    public function handle(User $user, array $input): array|ApiFile
    {
        $this->limit($user, 'undo', 20);
        $id = (string) $input['batch'];
        abort_if($this->flow->undo($this->view->viewer($user), $id) === null, 404);

        return $this->batchOrFail($user, $id);
    }
}
