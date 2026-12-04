<?php

namespace App\Api\Capabilities\Finance\Import;

use App\Api\ApiDenied;
use App\Api\ApiFile;
use App\Api\Capabilities\Finance\FinanceForm;
use App\Finance\Import\ImportError;
use App\Finance\Import\ImportFlow;
use App\Http\Requests\Finance\ImportPreviewRequest;
use App\Models\User;
use Illuminate\Http\Exceptions\HttpResponseException;

/** Mapping-step preview of an uploaded CSV, nothing is stored. Same checks and answers as the web preview. */
class PreviewImport extends ImportHandler
{
    public function handle(User $user, array $input): array|ApiFile
    {
        $this->limit($user, 'preview', 30);
        $this->view->viewer($user);

        try {
            $request = FinanceForm::resolve(ImportPreviewRequest::class, $user, 'POST', 'finance/import/preview', [], $input);
        } catch (HttpResponseException $e) {
            // The web request answers a refusal as JSON {error: code}; the code is the same set of file codes.
            $content = json_decode((string) $e->getResponse()->getContent(), true);
            $code = is_array($content) && is_string($content['error'] ?? null) ? $content['error'] : 'binary';

            throw new ApiDenied('validation_failed', [], ['file.'.$code]);
        }

        try {
            $p = $this->flow->preview(
                $this->bytes($input),
                $request->filled('encoding') ? (string) $request->input('encoding') : null,
                $request->input('delimiter'),
                $request->filled('header_row') ? (int) $request->input('header_row') : null,
            );
        } catch (ImportError $e) {
            throw new ApiDenied('validation_failed', [], ['file.'.ImportFlow::previewError((string) $e->code)]);
        }

        return [
            'suggested' => $p['suggested'],
            'encoding' => $p['encoding'],
            'delimiter' => $p['delimiter'],
            'header_row' => $p['headerRow'],
            'headers' => $p['headers'],
            'sample' => $p['sample'],
            'record_count' => $p['recordCount'],
        ];
    }
}
