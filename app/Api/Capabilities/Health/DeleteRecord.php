<?php

namespace App\Api\Capabilities\Health;

use App\Access\AccessLevel;
use App\Api\ApiFile;
use App\Medical\Queries\ArchiveQuery;
use App\Models\User;

/** Deletes inside the delete window, archives after it (the server decides, as in the web); answers which happened. */
abstract class DeleteRecord extends RecordHandler
{
    public function __construct(private readonly HealthView $view, private readonly ArchiveQuery $archive) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $viewer = $this->view->viewer($user);
        $subject = $this->view->subject($viewer, (string) $input['person'], AccessLevel::Edit);
        $result = $this->archive->remove($viewer, $subject, $this->kind(), (string) $input[$this->kind()]);
        abort_if($result === null, 404);

        return ['outcome' => $result['outcome']];
    }
}
