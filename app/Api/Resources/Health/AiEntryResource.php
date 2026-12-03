<?php

namespace App\Api\Resources\Health;

use App\Api\ApiResource;

/**
 * The review of one AI proposal as the web review page shows it: the run, and per section the proposed entries with their
 * fields and decision state. Fields are extracted text: data, never interpreted.
 */
final class AiEntryResource implements ApiResource
{
    /** @return array<string, string> */
    public static function schema(): array
    {
        return [
            'person_id' => 'string', 'document' => 'object', 'provenance' => 'object|null', 'newer_waiting' => 'object|null',
            'extraction' => 'object', 'newest_extraction_id' => 'string|null', 'consent_on' => 'boolean', 'specialties' => 'array',
        ];
    }

    /**
     * @param  array<string, mixed>  $props  AiReviewQuery::review() output that is not a redirect
     * @return array<string, mixed>
     */
    public static function make(array $props): array
    {
        $x = $props['extraction'];
        $sections = [];
        foreach ($x['sections'] as $name => $items) {
            $sections[$name] = array_map(fn (array $i) => [
                'key' => (string) $i['key'],
                'fields' => $i['fields'],
                'state' => (string) $i['state'],
                'record_id' => $i['recordId'],
                'edited' => (bool) $i['edited'],
            ], $items);
        }

        return [
            'person_id' => (string) $props['person']['id'],
            'document' => [
                'id' => (string) $props['document']['id'],
                'kind' => (string) $props['document']['kind'],
                'title' => (string) $props['document']['title'],
                'page_count' => $props['document']['pageCount'],
            ],
            'provenance' => $props['provenance'],
            'newer_waiting' => $props['newerWaiting'] === null ? null : ['id' => $props['newerWaiting']['id'], 'available_at' => $props['newerWaiting']['availableAt']],
            'extraction' => [
                'id' => (string) $x['id'],
                'status' => (string) $x['status'],
                'run_at' => $x['runAt'],
                'available_at' => $x['availableAt'] ?? null,
                'pages_read' => $x['pagesRead'],
                'pages_total' => $x['pagesTotal'],
                'document_date' => $x['documentDate'],
                'specialty_key' => $x['specialtyKey'],
                'read_only' => (bool) $x['readOnly'],
                'pending' => (int) $x['pending'],
                'sections' => $sections,
            ],
            'newest_extraction_id' => $props['newestExtractionId'],
            'consent_on' => (bool) $props['consentOn'],
            'specialties' => $props['specialties'],
        ];
    }
}
