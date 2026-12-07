<?php

namespace App\Api\Resources\Health;

use App\Api\ApiResource;

/** The newest AI run of a document as the web status map shows it (a flag for saved text, never the text). */
final class AiRunResource implements ApiResource
{
    /** @return array<string, string> */
    public static function schema(): array
    {
        return [
            'document_id' => 'string', 'extraction_id' => 'string', 'status' => 'string', 'mode' => 'string', 'text_saved' => 'boolean',
            'cancel_reason' => 'string|null', 'pages_read' => 'integer|null', 'pages_total' => 'integer|null', 'ready_extraction_id' => 'string|null',
            'available_at' => 'string|null', 'failure_code' => 'string|null', 'agent' => 'string|null', 'model' => 'string|null',
            'entry_count' => 'integer|null', 'pending' => 'integer|null',
        ];
    }

    /**
     * @param  array<string, mixed>  $run  one value of AiRunQuery::statusMap()
     * @return array<string, mixed>
     */
    public static function make(string $documentId, array $run): array
    {
        return [
            'document_id' => $documentId,
            'extraction_id' => (string) $run['extractionId'],
            'status' => (string) $run['status'],
            'mode' => (string) $run['mode'],
            'text_saved' => (bool) $run['textSaved'],
            'cancel_reason' => $run['cancelReason'],
            'pages_read' => $run['pagesRead'],
            'pages_total' => $run['pagesTotal'],
            'ready_extraction_id' => $run['readyExtractionId'],
            'available_at' => $run['availableAt'] ?? null,
            'failure_code' => $run['failureCode'] ?? null,
            'agent' => $run['agent'] ?? null,
            'model' => $run['model'] ?? null,
            'entry_count' => $run['entryCount'] ?? null,
            'pending' => $run['pending'] ?? null,
        ];
    }
}
