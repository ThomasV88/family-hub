<?php

namespace App\Api\Capabilities\Finance\Import;

use App\Api\ApiDenied;
use App\Api\ApiFile;
use App\Api\Capabilities\Finance\FinanceForm;
use App\Api\Capabilities\Finance\FinanceView;
use App\Finance\Import\ImportFlow;
use App\Finance\Queries\ImportQuery;
use App\Http\Requests\Finance\ImportCommitRequest;
use App\Models\User;

/**
 * Commit a draft batch with the rows ticked in include (and optional per-row categories), through the web request and
 * committer. An unknown, hidden or foreign batch is 404; a batch that is already committed is 409.
 */
class CommitImport extends ImportHandler
{
    public function __construct(FinanceView $view, ImportFlow $flow, private readonly ImportQuery $imports)
    {
        parent::__construct($view, $flow);
    }

    public function handle(User $user, array $input): array|ApiFile
    {
        $this->limit($user, 'commit', 20);
        $viewer = $this->view->viewer($user);
        $id = (string) $input['batch'];
        $found = $this->imports->findBatchForViewer($viewer, $id);
        abort_if($found === null, 404);
        if ($found->status === 'committed') {
            throw new ApiDenied('conflict');
        }

        $request = FinanceForm::resolve(ImportCommitRequest::class, $user, 'POST', 'finance/import/{batch}/commit', ['batch' => $id], $input);
        if (! $this->flow->commit($viewer, $request->batchId(), $request->included(), $request->categories())) {
            throw new ApiDenied('conflict');
        }

        return $this->batchOrFail($user, $request->batchId());
    }
}
