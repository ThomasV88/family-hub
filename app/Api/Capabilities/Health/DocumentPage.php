<?php

namespace App\Api\Capabilities\Health;

use App\Api\ApiFile;
use App\Medical\Documents\MedicalDocumentStore;
use App\Medical\Documents\PdfRasterizer;
use App\Models\User;
use InvalidArgumentException;

/** One page of a PDF as a JPEG, rendered per request and never stored. A bad page, a non-PDF or an unreadable PDF answers 404. */
class DocumentPage extends DocumentHandler
{
    public function handle(User $user, array $input): array|ApiFile
    {
        [, , $row] = $this->document($user, $input);
        $page = (int) $input['page'];
        abort_unless($row->kind === 'pdf' && $page >= 1 && $page <= (int) config('ai.pdf.view_max_pages'), 404);

        try {
            $absolute = app(MedicalDocumentStore::class)->absolutePath((string) $row->path);
        } catch (InvalidArgumentException) {
            abort(404);
        }
        abort_unless(is_file($absolute), 404);
        $bytes = app(PdfRasterizer::class)->page($absolute, $page);
        abort_if($bytes === null, 404);

        return new ApiFile('medical', '', 'image/jpeg', 'page-'.$page.'.jpg', $bytes);
    }
}
