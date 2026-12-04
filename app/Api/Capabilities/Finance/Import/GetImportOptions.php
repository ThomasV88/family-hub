<?php

namespace App\Api\Capabilities\Finance\Import;

use App\Api\ApiFile;
use App\Models\User;

/** What the import wizard start page shows: the accounts the holder may import into, saved profiles, recent batches, limits and allowed settings. */
class GetImportOptions extends ImportHandler
{
    public function handle(User $user, array $input): array|ApiFile
    {
        $o = $this->flow->options($this->view->viewer($user));

        return [
            'accounts' => $o['accounts'],
            'profiles' => $o['profiles'],
            'history' => array_map(fn (array $h) => [
                'id' => $h['id'],
                'created_at' => $h['createdAt'],
                'account_id' => $h['accountId'],
                'account_name' => $h['accountName'],
                'added_count' => $h['addedCount'],
                'status' => $h['status'],
                'can_undo' => $h['canUndo'],
            ], $o['history']),
            'limits' => ['max_bytes' => $o['limits']['maxBytes'], 'max_rows' => $o['limits']['maxRows']],
            'encodings' => $o['encodings'],
            'date_formats' => $o['dateFormats'],
            'delimiters' => $o['delimiters'],
        ];
    }
}
