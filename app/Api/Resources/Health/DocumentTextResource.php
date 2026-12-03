<?php

namespace App\Api\Resources\Health;

use App\Api\ApiResource;

/** The recognised text of a document, page by page, as the web text route answers. */
final class DocumentTextResource implements ApiResource
{
    /** @return array<string, string> */
    public static function schema(): array
    {
        return ['pages' => 'array', 'pages_read' => 'integer', 'pages_total' => 'integer', 'complete' => 'boolean', 'language' => 'string|null'];
    }

    /** @return array<string, mixed> */
    public static function make(object $text): array
    {
        $pages = [];
        foreach ($text->pages() as $index => $page) {
            $pages[] = ['page' => $index + 1, 'text' => $page];
        }

        return [
            'pages' => $pages,
            'pages_read' => (int) $text->pagesRead,
            'pages_total' => (int) $text->pagesTotal,
            'complete' => (bool) $text->complete,
            'language' => $text->language,
        ];
    }
}
