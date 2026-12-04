<?php

use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->originalEnv = app()->environment();
    app()['env'] = 'staging';
    Storage::fake('medical');
    Storage::fake('local');
});

afterEach(function () {
    Carbon::setTestNow();
    CarbonImmutable::setTestNow();
    app()['env'] = $this->originalEnv;
});

/** Every finance row in a stable order, with the account name, so a failure shows the first differing row. */
function financeSeedRows(): array
{
    return [
        'transactions' => DB::table('finance_transactions as t')
            ->join('finance_accounts as a', 'a.id', '=', 't.account_id')
            ->orderBy('t.booked_on')->orderBy('a.name')->orderBy('t.description')->orderBy('t.amount_minor')->orderBy('t.kind')
            ->get(['t.booked_on', 't.description', 't.amount_minor', 'a.name as account', 't.kind'])
            ->map(fn ($r) => "{$r->booked_on} | {$r->account} | {$r->kind} | {$r->description} | {$r->amount_minor}")->all(),
        'matches' => DB::table('finance_recurring_matches')->count(),
    ];
}

function financeSeedAt(string $moment): array
{
    $now = CarbonImmutable::parse($moment, (string) config('family.timezone'));
    Carbon::setTestNow($now);
    CarbonImmutable::setTestNow($now);
    test()->artisan('staging:seed --force')->assertExitCode(0);

    return financeSeedRows();
}

function firstDifference(array $a, array $b): string
{
    foreach ($a['transactions'] as $i => $row) {
        if (($b['transactions'][$i] ?? null) !== $row) {
            return "row {$i}: first=[{$row}] second=[".($b['transactions'][$i] ?? 'missing').']';
        }
    }

    return 'counts differ: '.count($a['transactions']).' vs '.count($b['transactions']);
}

it('seeds identical finance rows twice on the same day', function (string $moment) {
    $first = financeSeedAt($moment);
    $second = financeSeedAt($moment);

    expect($second['matches'])->toBe($first['matches']);
    expect($second['transactions'] === $first['transactions'])->toBeTrue(firstDifference($first, $second));
})->with([
    'ordinary day' => '2026-12-04 12:00',
    'first of the month, just after midnight' => '2026-12-01 00:30',
    'last day of a month, late' => '2026-11-30 23:30',
    'year boundary' => '2027-01-01 08:00',
    'end of February' => '2026-02-28 12:00',
]);

it('seeds the same finance rows into an empty database and over existing demo data', function () {
    $moment = '2026-12-04 12:00';
    $now = CarbonImmutable::parse($moment, (string) config('family.timezone'));
    Carbon::setTestNow($now);
    CarbonImmutable::setTestNow($now);

    $empty = financeSeedAt($moment);
    $reseed = financeSeedAt($moment);
    $again = financeSeedAt($moment);

    expect($reseed['transactions'] === $empty['transactions'])->toBeTrue(firstDifference($empty, $reseed));
    expect($again['transactions'] === $empty['transactions'])->toBeTrue(firstDifference($empty, $again));
});
