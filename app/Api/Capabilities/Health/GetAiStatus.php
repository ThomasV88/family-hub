<?php

namespace App\Api\Capabilities\Health;

use App\Api\ApiFile;
use App\Api\Resources\Health\AiRunResource;
use App\Medical\Ai\Agents\AgentRegistry;
use App\Medical\Queries\AiRunQuery;
use App\Medical\Queries\DocumentQuery;
use App\Models\User;

/** The newest AI run per document of a person (counts only for members who can change records) and whether an agent is usable now. */
class GetAiStatus extends DocumentHandler
{
    public function __construct(HealthView $view, DocumentQuery $documents, private readonly AiRunQuery $runs, private readonly AgentRegistry $agents)
    {
        parent::__construct($view, $documents);
    }

    public function handle(User $user, array $input): array|ApiFile
    {
        [$viewer, $subject] = $this->person($user, $input);
        $data = [];
        foreach ($this->runs->statusMap($viewer, $subject) as $documentId => $run) {
            $data[] = AiRunResource::make((string) $documentId, $run);
        }

        return ['data' => $data, 'available' => $this->agents->anyRunnable()];
    }
}
