<?php

namespace App\Finance\Import;

use App\Finance\Queries\AccountQuery;
use App\Finance\Queries\ImportQuery;
use App\Finance\Recurring\RecurringMatchService;
use App\Finance\Viewer;
use App\Models\FinanceAccount;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * The CSV import orchestration shared by the web wizard (ImportController) and the REST API. Everything here works on
 * bytes in memory, nothing is stored or logged but the parsed rows of a draft batch. Visibility is decided by the
 * queries it calls (hidden account or foreign draft = null / 0, which callers answer as 404).
 */
class ImportFlow
{
    private const SAMPLE_ROWS = 5;

    public function __construct(
        private readonly AccountQuery $accounts,
        private readonly ImportQuery $imports,
        private readonly ImportStager $stager,
        private readonly ImportCommitter $committer,
        private readonly ImportUndo $undo,
        private readonly RecurringMatchService $matching,
    ) {}

    /** The data of the wizard start page. @return array<string, mixed> */
    public function options(Viewer $viewer): array
    {
        return [
            'accounts' => $this->accounts->visible($viewer)->map(fn ($a) => [
                'id' => $a->id, 'name' => $a->name, 'currency' => $a->currency,
            ])->values()->all(),
            'profiles' => array_map(fn ($p) => [
                'id' => $p->id,
                'name' => $p->name,
                'settings' => $this->safeSettings((array) $p->settings),
            ], $this->imports->profiles()),
            'history' => array_map(fn ($b) => [
                'id' => $b->id,
                'createdAt' => CarbonImmutable::parse($b->created_at)->toIso8601String(),
                'accountId' => $b->account_id,
                'accountName' => $b->account_name,
                'addedCount' => (int) $b->added_count,
                'status' => $b->status,
                'canUndo' => $b->status === 'committed' && $viewer->canEdit(),
            ], $this->imports->history($viewer)),
            'limits' => [
                'maxBytes' => (int) config('finance.import.max_bytes'),
                'maxRows' => (int) config('finance.import.max_rows'),
            ],
            'encodings' => config('finance.import.encodings'),
            'dateFormats' => config('finance.import.date_formats'),
            'delimiters' => config('finance.import.delimiters'),
        ];
    }

    /**
     * Mapping-step preview of a file.
     *
     * @param  mixed  $delimiter  raw delimiter input (empty or unknown = guessed)
     * @return array<string, mixed>
     *
     * @throws ImportError code 'too_large'|'binary'|'decode_failed'|'too_many_rows'|'empty'
     */
    public function preview(string $bytes, ?string $encoding, mixed $delimiter, ?int $headerRow): array
    {
        $decoded = Decoder::decode($bytes, $encoding);
        $delimiter = $this->delimiter($delimiter);
        $guessed = CsvReader::guessDelimiter($decoded->text);
        $delimiter ??= $guessed;
        $records = CsvReader::rows($decoded->text, $delimiter, (int) config('finance.import.max_rows'));

        $headerRow ??= $this->guessHeaderRow($records);
        $after = array_slice($records, $headerRow);
        if (count($after) > (int) config('finance.import.max_rows')) {
            throw new ImportError('too_many_rows');
        }
        if ($after === []) {
            throw new ImportError('empty');
        }

        return [
            'suggested' => ['encoding' => $decoded->suggested, 'reason' => $decoded->reason, 'delimiter' => $guessed],
            'encoding' => $decoded->encoding,
            'delimiter' => $delimiter,
            'headerRow' => $headerRow,
            'headers' => $headerRow > 0 ? array_map(fn ($c) => trim((string) $c), $records[$headerRow - 1] ?? []) : [],
            'sample' => array_map(fn (array $r) => array_values($r), array_slice($after, 0, self::SAMPLE_ROWS)),
            'recordCount' => count($after),
        ];
    }

    /** The error code a preview shows for a refusal. */
    public static function previewError(string $code): string
    {
        return in_array($code, ['too_large', 'binary', 'decode_failed', 'too_many_rows', 'empty'], true) ? $code : 'decode_failed';
    }

    /**
     * Stage a draft batch (and optionally save the profile). The account must already be resolved as visible.
     *
     * @return string the draft batch id
     *
     * @throws ImportError
     */
    public function stage(Viewer $viewer, FinanceAccount $account, string $bytes, ProfileSpec $spec, bool $usesSavedProfile, ?string $profileNameToSave, ?ProfileSpec $storable): string
    {
        $batchId = $this->stager->stage($viewer, $account, $bytes, $spec, $usesSavedProfile);

        if ($profileNameToSave !== null && $storable !== null) {
            $this->imports->createProfile($profileNameToSave, $storable->toArray(), $viewer->userId());
        }

        return $batchId;
    }

    /** The batch as the review page shows it; null when it is hidden, foreign (draft) or unknown. @return array<string, mixed>|null */
    public function batch(Viewer $viewer, string $id): ?array
    {
        $found = $this->imports->findBatchForViewer($viewer, $id);
        if ($found === null) {
            return null;
        }

        $draft = $found->status === 'draft';
        $rows = [];
        if ($draft) {
            $staged = $this->imports->batchRows($viewer, (string) $found->id);
            $matchNames = $this->matching->previewMatches($viewer, (string) $found->account_id, $staged);
            $rows = array_map(fn ($r) => [
                'id' => $r->id,
                'rowNo' => (int) $r->row_no,
                'bookedOn' => $r->booked_on,
                'description' => $r->description,
                'counterparty' => $r->counterparty,
                'amountMinor' => $r->amount_minor === null ? null : (string) $r->amount_minor,
                'kind' => $r->kind,
                'state' => $r->state,
                'errorCode' => $r->error_code,
                'include' => (bool) $r->include,
                'probable' => $r->probable_transaction_id === null ? null : [
                    'description' => $r->probable_description,
                    'bookedOn' => $r->probable_booked_on,
                    'amountMinor' => (string) $r->probable_amount_minor,
                ],
                'matchName' => $matchNames[(string) $r->id] ?? null,
            ], $staged);
        }

        return [
            'id' => $found->id,
            'status' => $found->status,
            'accountId' => $found->account_id,
            'accountName' => $found->account_name,
            'currency' => $found->account_currency,
            'counts' => $this->imports->counts($viewer, (string) $found->id),
            'rows' => $rows,
            'result' => $draft ? null : [
                'added' => (int) $found->added_count,
                'matched' => (int) $found->matched_count,
                'kept' => $found->kept_count === null ? 0 : (int) $found->kept_count,
            ],
        ];
    }

    /**
     * @param  list<string>  $include  validated staged row ids
     * @param  array<string, string>  $categories  staged row id => category id
     * @return bool false when the batch was no longer a draft
     */
    public function commit(Viewer $viewer, string $batchId, array $include, array $categories): bool
    {
        return $this->committer->commit($viewer, $batchId, $include, $categories);
    }

    /**
     * @return array{kept: int, already: bool}|null null = 404 (hidden, unknown, still a draft)
     */
    public function undo(Viewer $viewer, string $batchId): ?array
    {
        $found = $this->imports->findBatchForViewer($viewer, $batchId);
        if ($found === null || $found->status === 'draft') {
            return null;
        }
        if ($found->status === 'undone') {
            return ['kept' => 0, 'already' => true];
        }

        $result = $this->undo->undo($viewer, (string) $found->id);
        if ($result === null) {
            return null;
        }

        return ['kept' => (int) $result['kept'], 'already' => false];
    }

    /** True when a draft of the viewer was deleted. */
    public function discard(Viewer $viewer, string $batchId): bool
    {
        return Str::isUuid($batchId) && $this->imports->deleteDraft($viewer, $batchId) > 0;
    }

    private function delimiter(mixed $raw): ?string
    {
        if (! is_string($raw) || $raw === '') {
            return null;
        }
        $raw = $raw === 'tab' ? "\t" : $raw;

        return in_array($raw, config('finance.import.delimiters'), true) ? $raw : null;
    }

    /** @param  list<list<string>>  $records 1-based number of the first row that has the widest layout of the first 30 rows */
    private function guessHeaderRow(array $records): int
    {
        $head = array_slice($records, 0, 30);
        $widest = 0;
        foreach ($head as $row) {
            $widest = max($widest, count($row));
        }
        foreach ($head as $i => $row) {
            if (count($row) === $widest) {
                return $i + 1;
            }
        }

        return 0;
    }

    /**
     * @param  array<string, mixed>  $settings
     * @return array<string, mixed>
     */
    private function safeSettings(array $settings): array
    {
        try {
            return ProfileSpec::fromArray($settings)->toArray();
        } catch (InvalidArgumentException) {
            return [];
        }
    }
}
