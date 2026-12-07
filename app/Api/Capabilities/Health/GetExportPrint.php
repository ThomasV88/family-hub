<?php

namespace App\Api\Capabilities\Health;

use App\Api\ApiFile;
use App\Models\User;

/** The export model the web print page renders (person, records, documents as titles), as JSON. Audited before it is built. */
class GetExportPrint extends ExportHandler
{
    public function handle(User $user, array $input): array|ApiFile
    {
        [$viewer, $subject, $options] = $this->prepare($user, $input, 'json');

        return array_diff_key($this->exporter->build($viewer, $subject, $options), ['generated_at' => true]);
    }
}
