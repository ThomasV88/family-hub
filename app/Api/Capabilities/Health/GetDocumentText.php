<?php

namespace App\Api\Capabilities\Health;

use App\Api\ApiFile;
use App\Api\Resources\Health\DocumentTextResource;
use App\Medical\Queries\DocumentQuery;
use App\Medical\Queries\DocumentTextQuery;
use App\Models\User;

/** The recognised text of a visible document, page by page. A visible document without text is a plain 404, as on the web. */
class GetDocumentText extends DocumentHandler
{
    public function __construct(HealthView $view, DocumentQuery $documents, private readonly DocumentTextQuery $texts)
    {
        parent::__construct($view, $documents);
    }

    public function handle(User $user, array $input): array|ApiFile
    {
        [$viewer, $subject, $document] = $this->document($user, $input);
        $text = $this->texts->forDocument($viewer, $subject, (string) $document->getKey()) ?? abort(404);

        return DocumentTextResource::make($text);
    }
}
