<?php

namespace App\Api\Capabilities\Finance\Import;

use App\Api\ApiDenied;
use App\Api\ApiFile;
use App\Api\Capabilities\Finance\FinanceForm;
use App\Api\Capabilities\Finance\FinanceView;
use App\Finance\Import\ImportError;
use App\Finance\Import\ImportFlow;
use App\Finance\Queries\AccountQuery;
use App\Http\Requests\Finance\ImportUploadRequest;
use App\Models\User;

/**
 * Stage an uploaded statement as a draft batch. The web ImportUploadRequest resolves the settings or saved profile; an
 * account the holder is not a member of is a 404 identical to an unknown id, checked before anything else.
 */
class StageImport extends ImportHandler
{
    public function __construct(FinanceView $view, ImportFlow $flow, private readonly AccountQuery $accounts)
    {
        parent::__construct($view, $flow);
    }

    public function handle(User $user, array $input): array|ApiFile
    {
        $this->limit($user, 'store', 10);
        $viewer = $this->view->viewer($user);
        if (is_string($input['account_id'] ?? null) && trim($input['account_id']) !== '') {
            abort_if($this->accounts->findVisible($viewer, trim($input['account_id'])) === null, 404);
        }

        $request = FinanceForm::resolve(ImportUploadRequest::class, $user, 'POST', 'finance/import', [], $input);

        try {
            $batchId = $this->flow->stage(
                $viewer, $request->account(), $this->bytes($input), $request->spec(), $request->usesSavedProfile(),
                $request->profileNameToSave(), $request->storableSpec(),
            );
        } catch (ImportError $e) {
            $code = (string) $e->code;

            throw new ApiDenied('validation_failed', [], [$code === 'profile_mismatch' ? 'profile_id.profile_mismatch' : 'file.'.$code]);
        }

        return ['batch_id' => $batchId];
    }
}
