<?php

namespace App\Api\Resources\Health;

use App\Api\ApiResource;

/** One document hit of the search: ids, titles and the matching snippets of the recognised text. */
final class SearchHitResource implements ApiResource
{
    /** @return array<string, string> */
    public static function schema(): array
    {
        return [
            'document_id' => 'string', 'person_id' => 'string', 'person_name' => 'string', 'title' => 'string', 'uploaded_on' => 'string',
            'visit_id' => 'string|null', 'visit_doctor' => 'string|null', 'visit_on' => 'string|null', 'visit_specialty' => 'string|null',
            'page' => 'integer|null', 'snippets' => 'array', 'text_complete' => 'boolean', 'pages_read' => 'integer|null', 'pages_total' => 'integer|null',
        ];
    }

    /**
     * @param  array<string, mixed>  $hit  one item of DocumentSearchQuery::search()
     * @return array<string, mixed>
     */
    public static function make(array $hit): array
    {
        return [
            'document_id' => (string) $hit['documentId'],
            'person_id' => (string) $hit['personId'],
            'person_name' => (string) $hit['personName'],
            'title' => (string) $hit['title'],
            'uploaded_on' => (string) $hit['uploadedOn'],
            'visit_id' => $hit['visitId'],
            'visit_doctor' => $hit['visitName'],
            'visit_on' => $hit['visitOn'],
            'visit_specialty' => $hit['visitSpecialty'],
            'page' => $hit['page'],
            'snippets' => $hit['snippets'],
            'text_complete' => (bool) $hit['textComplete'],
            'pages_read' => $hit['pagesRead'],
            'pages_total' => $hit['pagesTotal'],
        ];
    }
}
