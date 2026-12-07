<?php

namespace App\Api\Capabilities\Health;

use App\Api\ApiFile;
use App\Models\User;

/** The thumbnail or the view-size JPEG of an image document (variant thumb or view). Other kinds have no preview. */
class DocumentPreview extends DocumentFile
{
    public function handle(User $user, array $input): array|ApiFile
    {
        [, , $row] = $this->document($user, $input);
        abort_unless($row->kind === 'image', 404);
        $variant = (string) ($input['variant'] ?? 'thumb');
        $relative = $variant === 'view' ? (string) $row->path : (string) $row->thumb_path;
        $this->assertStored($relative);

        return new ApiFile('medical', $relative, 'image/jpeg', 'preview-'.($variant === 'view' ? 'view' : 'thumb').'.jpg');
    }
}
