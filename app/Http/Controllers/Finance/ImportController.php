<?php

namespace App\Http\Controllers\Finance;

use App\Finance\FinancePage;
use App\Finance\Import\ImportError;
use App\Finance\Import\ImportFlow;
use App\Finance\Viewer;
use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\ImportCommitRequest;
use App\Http\Requests\Finance\ImportPreviewRequest;
use App\Http\Requests\Finance\ImportUploadRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * CSV import, web adapter over ImportFlow (shared with the REST API). The uploaded file is read once from its
 * temporary path into memory and never stored, moved or logged; only the parsed rows of a draft batch are kept.
 */
class ImportController extends Controller
{
    public function __construct(private readonly ImportFlow $flow) {}

    public function index(Request $request, FinancePage $page): Response
    {
        $viewer = Viewer::for($request->user());

        return Inertia::render('Finance/Import', [
            'finance' => $page->props($viewer, $request),
            'import' => $this->flow->options($viewer),
        ]);
    }

    public function preview(ImportPreviewRequest $request): JsonResponse
    {
        Viewer::for($request->user());
        $bytes = $this->read($request);
        $headers = ['Cache-Control' => 'no-store'];

        try {
            $payload = $this->flow->preview(
                $bytes,
                $request->filled('encoding') ? (string) $request->input('encoding') : null,
                $request->input('delimiter'),
                $request->filled('header_row') ? (int) $request->input('header_row') : null,
            );
        } catch (ImportError $e) {
            return response()->json(['error' => ImportFlow::previewError((string) $e->code)], 422, $headers);
        }

        return response()->json($payload, 200, $headers);
    }

    public function store(ImportUploadRequest $request): RedirectResponse
    {
        $viewer = Viewer::for($request->user());
        $bytes = $this->read($request);
        $failKey = $request->usesSavedProfile() ? 'profile_id' : 'settings';

        try {
            $batchId = $this->flow->stage(
                $viewer, $request->account(), $bytes, $request->spec(), $request->usesSavedProfile(),
                $request->profileNameToSave(), $request->storableSpec(),
            );
        } catch (ImportError $e) {
            $code = (string) $e->code;

            return back()->withErrors($code === 'profile_mismatch'
                ? [$failKey => 'finance.imp.err_profile']
                : ['file' => $this->storeError($code)]);
        }

        return redirect()->route('finance.import.show', ['batch' => $batchId], 303);
    }

    public function show(Request $request, string $batch): Response
    {
        $viewer = Viewer::for($request->user());
        $found = $this->flow->batch($viewer, $batch);
        abort_if($found === null, 404);

        return Inertia::render('Finance/ImportBatch', [
            'finance' => app(FinancePage::class)->props($viewer, $request),
            'batch' => $found,
        ]);
    }

    public function commit(ImportCommitRequest $request): RedirectResponse
    {
        $viewer = Viewer::for($request->user());
        $this->flow->commit($viewer, $request->batchId(), $request->included(), $request->categories());

        return redirect()->route('finance.import.show', ['batch' => $request->batchId()], 303);
    }

    public function undo(Request $request, string $batch): RedirectResponse
    {
        $viewer = Viewer::for($request->user());
        $result = $this->flow->undo($viewer, $batch);
        abort_if($result === null, 404);
        $back = redirect()->back(303, [], route('finance.import.show', ['batch' => $batch]));
        if ($result['already']) {
            return $back;
        }

        $back->with('toast', ['key' => 'finance.toast.imp_undone']);
        if ($result['kept'] > 0) {
            $back->with('toast_kept', ['key' => 'finance.toast.imp_undone_kept', 'kept' => $result['kept'], 'params' => ['n' => $result['kept']]]);
        }

        return $back;
    }

    public function discard(Request $request, string $batch): RedirectResponse
    {
        $viewer = Viewer::for($request->user());
        abort_if(! $this->flow->discard($viewer, $batch), 404);

        return redirect()->route('finance.import.index', [], 303);
    }

    /** The upload is read once into memory; it is never stored or moved. */
    private function read(Request $request): string
    {
        $file = $request->file('file');
        $bytes = $file === null ? false : file_get_contents($file->getRealPath());

        return $bytes === false ? '' : $bytes;
    }

    private function storeError(string $code): string
    {
        return match ($code) {
            'too_large' => 'finance.imp.err_size',
            'too_many_rows' => 'finance.imp.err_rows',
            'decode_failed' => 'finance.imp.err_decode',
            default => 'finance.imp.err_type',
        };
    }
}
