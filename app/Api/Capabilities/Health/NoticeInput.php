<?php

namespace App\Api\Capabilities\Health;

use App\Api\ApiDenied;
use App\Api\ConsentAudit;
use App\Medical\Queries\AiRunQuery;
use App\Medical\Viewer;
use App\Models\User;

/**
 * The notice inputs of the three capabilities that start provider work (run, batch create, rescan) and their consent
 * audit. SENSITIVE: acknowledging the "document leaves the server" notice (and the stored-text statement) lets documents
 * go to an AI provider, so every acknowledgement that is actually stored leaves api_consent_recorded rows (kind
 * health_ai_notice, and health_ocr_notice when the text statement was acknowledged) written in the same transaction as the
 * acknowledgement, before it. A failing audit write stores nothing; an outcome that did not store the acknowledgement
 * (stale providers, a refusal for another reason, an open batch) rolls the rows back. The per-person AI consent is a
 * separate switch that this never touches. The owner accepted the residual prompt-injection risk of this input.
 */
class NoticeInput
{
    public const RULES = [
        'acknowledged' => ['sometimes', 'boolean'],
        'providers' => ['sometimes', 'array', 'max:5'],
        'providers.*' => ['string', 'in:codex,copilot'],
        'text_notice' => ['sometimes', 'boolean'],
    ];

    public function __construct(private readonly AiRunQuery $runs, private readonly ConsentAudit $consent) {}

    /**
     * Runs the web query with the notice values of the request and answers its result unchanged.
     *
     * @param  callable(bool, ?list<string>, bool): mixed  $call  the query call (acknowledged, shown providers, text notice)
     */
    public function run(User $user, Viewer $viewer, string $subjectId, array $input, callable $call): mixed
    {
        $acknowledged = filter_var($input['acknowledged'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $providers = array_key_exists('providers', $input) ? array_values(array_map('strval', (array) $input['providers'])) : null;
        $text = filter_var($input['text_notice'] ?? false, FILTER_VALIDATE_BOOLEAN);

        // Nothing to acknowledge, or already acknowledged: the query decides alone and no consent event exists.
        if (! $acknowledged || $this->runs->noticeAcknowledged($viewer)) {
            return $call($acknowledged, $providers, $text);
        }

        $result = null;
        $stored = function () use (&$result, $call, $acknowledged, $providers, $text, $viewer): bool {
            $result = $call($acknowledged, $providers, $text);

            // Stored only if the query really wrote the acknowledgement (it does so only when it goes on to act).
            return $this->runs->noticeAcknowledged($viewer);
        };
        $inner = (bool) config('ai.ocr.enabled') && $text
            ? fn () => $this->consent->within($user, 'health_ocr_notice', $subjectId, 'ack', $stored)
            : $stored;
        $this->consent->within($user, 'health_ai_notice', $subjectId, 'ack', $inner);

        return $result;
    }

    /** The 409 of a missing notice: what a client would be acknowledging, provider keys and the flag only. */
    public function required(?array $providers): ApiDenied
    {
        return new ApiDenied('conflict', [], ['notice_required'], [
            'providers' => array_values(array_map('strval', $providers ?? $this->runs->providers())),
            'text_notice' => (bool) config('ai.ocr.enabled'),
        ]);
    }
}
