<?php

namespace App\Api\Capabilities\Health;

use App\Access\AccessLevel;
use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Medical\Queries\ArchiveQuery;
use App\Models\User;

/** Restores an archived record of an active person; `type` is in the body because route parameters are ids only. */
class RestoreRecord implements CapabilityHandler
{
    public function __construct(private readonly HealthView $view, private readonly ArchiveQuery $archive) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $viewer = $this->view->viewer($user);
        $subject = $this->view->subject($viewer, (string) $input['person'], AccessLevel::Edit);
        abort_unless($this->archive->restore($viewer, $subject, (string) $input['type'], (string) $input['record']), 404);

        return ['type' => (string) $input['type'], 'id' => (string) $input['record']];
    }
}
