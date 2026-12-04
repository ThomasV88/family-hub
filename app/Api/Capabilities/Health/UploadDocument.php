<?php

namespace App\Api\Capabilities\Health;

use App\Access\AccessLevel;
use App\Api\ApiDenied;
use App\Api\ApiFile;
use App\Api\Resources\Health\DocumentResource;
use App\Http\Requests\Health\StoreDocumentRequest;
use App\Medical\Batches\BatchKicker;
use App\Medical\Documents\DocumentRejected;
use App\Medical\Documents\MedicalDocumentStore;
use App\Medical\Queries\DocumentQuery;
use App\Medical\Queries\UploadBatchQuery;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * One file for one person, through the web's own pipeline: the same rules and size limit, the same content sniffing and
 * re-encoding (MedicalDocumentStore), the same per-person cap. The person is looked up before anything is validated, so a
 * hidden person answers 404 whatever the body holds. With an upload_batch_id the file joins that open batch exactly as on the
 * web (UploadBatchQuery::addDocument, then the batch is kicked); a batch that is closed, unknown or not the person's is one refusal. The client file name only seeds an editable title and is never stored.
 */
class UploadDocument extends DocumentHandler
{
    private const KEYS = [
        'too_large' => 'upload.err_size',
        'unsupported_type' => 'upload.err_type',
        'unreadable' => 'upload.err_read',
        'too_many_pixels' => 'upload.err_read',
        'limit_reached' => 'upload.err_limit',
    ];

    private const BATCH_KEYS = [
        'batch_full' => 'health.batch.err_full',
        'duplicate' => 'health.batch.err_duplicate',
        'batch_closed' => 'health.batch.err_closed',
    ];

    public function __construct(HealthView $view, DocumentQuery $documents, private readonly MedicalDocumentStore $store, private readonly UploadBatchQuery $batches, private readonly BatchKicker $kicker)
    {
        parent::__construct($view, $documents);
    }

    public function handle(User $user, array $input): array|ApiFile
    {
        [$viewer, $subject] = $this->person($user, $input, AccessLevel::Edit);

        $request = new StoreDocumentRequest;
        $validator = Validator::make($input, $request->rules(), $request->messages());
        if ($validator->fails()) {
            throw new ApiDenied('validation_failed', [], HealthForm::errorKeys($validator->errors()->messages()));
        }
        $file = $input['file'];
        if (! $file instanceof UploadedFile) {
            throw new ApiDenied('validation_failed', [], ['file.upload.err_read']);
        }
        $title = is_string($input['title'] ?? null) && $input['title'] !== '' ? $input['title'] : $this->defaultTitle($file);

        $batchId = is_string($input['upload_batch_id'] ?? null) && $input['upload_batch_id'] !== '' ? $input['upload_batch_id'] : null;
        $stored = null;
        $added = false;
        try {
            $visitId = $batchId === null ? $this->documents->resolveVisit($viewer, $subject, isset($input['visit_id']) ? (string) $input['visit_id'] : null) : null;
            if ($this->documents->countForSubject($viewer, $subject) >= (int) config('medical.max_documents_per_subject')) {
                throw new DocumentRejected('limit_reached');
            }
            $bytes = @file_get_contents((string) $file->getRealPath());
            if ($bytes === false) {
                throw new DocumentRejected('unreadable');
            }
            $stored = $this->store->put((string) $subject->getKey(), $bytes);
            unset($bytes);
            if ($batchId === null) {
                $created = $this->documents->create($viewer, $subject, $stored, $title, $visitId);
            } else {
                $item = $this->batches->addDocument($viewer, $subject, $batchId, $stored, $title, $user) ?? throw new DocumentRejected('batch_closed');
                // The document is pending inside the batch (not in the document list yet): answer from what was stored.
                $created = (object) ['id' => $item['documentId'], 'kind' => $stored['kind'], 'size_bytes' => $stored['size_bytes']];
                $added = true;
            }
        } catch (DocumentRejected $e) {
            $this->discard($stored);

            if (isset(self::BATCH_KEYS[$e->reason])) {
                throw new ApiDenied('validation_failed', [], ['upload_batch_id.'.self::BATCH_KEYS[$e->reason]]);
            }

            throw $e->reason === 'write_failed' || $e->reason === 'busy'
                ? new ApiDenied('server_error')
                : new ApiDenied('validation_failed', [], ['file.'.(self::KEYS[$e->reason] ?? 'upload.err_read')]);
        } catch (ValidationException $e) {
            $this->discard($stored);

            throw new ApiDenied('validation_failed', [], HealthForm::errorKeys($e->errors()));
        } catch (\Throwable $e) {
            $this->discard($stored);

            throw $e;
        }

        if ($added) {
            // After commit: the first document starts without waiting for the next tick (a no-op while AI is off).
            $this->kicker->kick((string) $batchId);

            return [
                'id' => (string) $created->id, 'kind' => (string) $created->kind, 'title' => $title, 'visit_id' => null,
                'uploaded_on' => now((string) config('family.timezone'))->format('Y-m-d'), 'size_bytes' => (int) $created->size_bytes, 'permanent_delete' => true,
            ];
        }

        return DocumentResource::make($created);
    }

    /** @param  array<string, mixed>|null  $stored */
    private function discard(?array $stored): void
    {
        if ($stored !== null) {
            $this->store->delete(array_values(array_filter([$stored['path'], $stored['thumb_path']])));
        }
    }

    private function defaultTitle(UploadedFile $file): string
    {
        $name = mb_convert_encoding($file->getClientOriginalName(), 'UTF-8', 'UTF-8');
        $name = pathinfo(str_replace('\\', '/', $name), PATHINFO_FILENAME);
        $name = trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', '', $name));

        return mb_substr($name !== '' ? $name : 'Document', 0, 120);
    }
}
