<?php

namespace App\Api\Capabilities\Finance\Import;

use App\Api\ApiDenied;
use App\Api\Capabilities\Finance\FinanceView;
use App\Api\CapabilityHandler;
use App\Api\Resources\Finance\ImportBatchResource;
use App\Finance\Import\ImportFlow;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Shared bits of the seven import handlers. The web limits per user (preview 30/min, store 10/min, commit, undo and
 * discard 20/min) are enforced here with the same numbers; the sensitive per-token throttle applies on top.
 */
abstract class ImportHandler implements CapabilityHandler
{
    public function __construct(protected readonly FinanceView $view, protected readonly ImportFlow $flow) {}

    protected function limit(User $user, string $step, int $perMinute): void
    {
        $key = 'api-finance-import-'.$step.':'.$user->getKey();
        if (RateLimiter::tooManyAttempts($key, $perMinute)) {
            throw new ApiDenied('too_many_requests', ['Retry-After' => (string) max(1, RateLimiter::availableIn($key))]);
        }
        RateLimiter::hit($key, 60);
    }

    /** The upload is read once into memory; it is never stored or moved. @param  array<string, mixed>  $input */
    protected function bytes(array $input): string
    {
        $file = $input['file'] ?? null;
        if (! $file instanceof UploadedFile) {
            throw new ApiDenied('validation_failed', [], ['file.imp.err_type']);
        }
        $bytes = @file_get_contents((string) $file->getRealPath());

        return $bytes === false ? '' : $bytes;
    }

    /** @return array<string, mixed> */
    protected function batchOrFail(User $user, string $id): array
    {
        $batch = $this->flow->batch($this->view->viewer($user), $id);
        abort_if($batch === null, 404);

        return ImportBatchResource::make($batch);
    }
}
