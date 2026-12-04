<?php

use App\Api\CapabilityRegistry;
use App\Models\FinanceCategory;
use App\Models\FinanceImportBatch;
use App\Models\FinanceImportRow;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\ApiActor;
use Tests\Support\FinancePrivacy;

/*
 * The finance leak net (FinancePrivacy, FinanceLeakSuiteTest, FinanceWriteParityTest) replayed with real bearer tokens:
 * hidden accounts never show in a read, a hidden id is the same 404 as a random one on every id capability, every SELECT
 * carries the membership predicate and every write is membership-scoped. Completeness is checked against the registry.
 */

/** The only statements of the category capabilities that may lack the membership predicate (same as the web suite). */
const FH_API_CATEGORY_EXEMPT = [
    '/^delete from finance_budgets as f where f\.category_id = \? and exists \(select 1 from finance_budgets as t where t\.category_id = \? and t\.currency = f\.currency and t\.effective_from = f\.effective_from\)$/',
    '/^update finance_(?:budgets|transactions|recurring|import_rows) set category_id = \? where category_id = \?$/',
];

/** @return array<string, mixed> */
function fhApiScenario(): array
{
    $ctx = FinancePrivacy::scenario();
    FinancePrivacy::seedVisible($ctx);
    FinancePrivacy::seedHidden($ctx);

    return $ctx;
}

/** @return array<string, string> */
function fhApiFullHeaders(User $user): array
{
    app('auth')->forgetGuards();
    app()->forgetScopedInstances();

    return ApiActor::headers($user, ['finance:read', 'finance:write', 'delete']);
}

/**
 * One request per finance write capability, against records the viewer can see. `hidden` is the same request aimed at a
 * record of an account the viewer is not a member of (null where the capability has no record id or the data is family-wide).
 *
 * @param  array<string, mixed>  $ctx
 * @return array<string, array{method: string, url: string, payload: array<string, mixed>, hidden: ?string}>
 */
function fhApiWrites(array $ctx): array
{
    $rec = $ctx['recurring'];
    $date = $rec['visibleDate'];
    $other = FinanceCategory::factory()->create();
    $groceries = FinanceCategory::query()->where('default_key', 'groceries')->value('id');
    $bill = fn (string $id, string $verb) => "/api/v1/finance/recurring/{$id}/bills/{$verb}";
    // Import batches (plan 17-26): a fresh draft to commit, a committed batch to undo and a draft to discard on the visible account.
    $commitDraft = FinanceImportBatch::factory()->forAccount($ctx['account'], $ctx['viewer'])->withRows(2, 'Visible commit row')->create();
    $undoBatch = FinanceImportBatch::factory()->forAccount($ctx['account'], $ctx['viewer'])->committed()->create();
    $discardDraft = FinanceImportBatch::factory()->forAccount($ctx['account'], $ctx['viewer'])->withRows(1, 'Visible discard row')->create();
    $hiddenBatch = $ctx['hidden']['importDraft'];

    return [
        'finance_create_transaction' => ['method' => 'POST', 'url' => '/api/v1/finance/transactions', 'hidden' => null,
            'payload' => ['kind' => 'expense', 'amount' => '3', 'booked_on' => '2026-03-20', 'description' => 'x', 'account_id' => $ctx['account']->id]],
        'finance_update_transaction' => ['method' => 'PATCH', 'url' => '/api/v1/finance/transactions/'.$ctx['tx']['expense'], 'hidden' => '/api/v1/finance/transactions/'.$ctx['hidden']['expense'],
            'payload' => ['amount' => '1,00', 'description' => 'x']],
        'finance_create_category' => ['method' => 'POST', 'url' => '/api/v1/finance/categories', 'hidden' => null,
            'payload' => ['kind' => 'expense', 'name' => 'Brand new']],
        'finance_update_category' => ['method' => 'PATCH', 'url' => '/api/v1/finance/categories/'.$ctx['category']['visible'], 'hidden' => null,
            'payload' => ['name' => 'Renamed']],
        'finance_create_budget' => ['method' => 'POST', 'url' => '/api/v1/finance/budgets', 'hidden' => null,
            'payload' => ['category_id' => $other->id, 'currency' => 'EUR', 'amount' => '10', 'from_month' => '2026-04']],
        'finance_update_budget' => ['method' => 'PATCH', 'url' => '/api/v1/finance/budgets/'.$ctx['budget']['visible'], 'hidden' => '/api/v1/finance/budgets/'.$ctx['budget']['hidden'],
            'payload' => ['amount' => '1,00', 'from_month' => '2026-03']],
        'finance_create_recurring' => ['method' => 'POST', 'url' => '/api/v1/finance/recurring', 'hidden' => null,
            'payload' => ['account_id' => $ctx['account']->id, 'name' => 'New rec', 'amount' => '5', 'starts_on' => '2026-05-01', 'recurrence' => ['kind' => 'monthly_day']]],
        'finance_update_recurring' => ['method' => 'PATCH', 'url' => '/api/v1/finance/recurring/'.$rec['visible'], 'hidden' => '/api/v1/finance/recurring/'.$rec['hidden'],
            'payload' => ['name' => 'x']],
        'finance_record_bill' => ['method' => 'POST', 'url' => $bill($rec['visible'], 'record'), 'hidden' => $bill($rec['hidden'], 'record'),
            'payload' => ['due_date' => $date, 'amount' => '1,00']],
        'finance_match_bill' => ['method' => 'POST', 'url' => $bill($rec['visible'], 'match'), 'hidden' => $bill($rec['hidden'], 'match'),
            'payload' => ['due_date' => $date, 'transaction_id' => $ctx['tx']['expense']]],
        'finance_unmatch_bill' => ['method' => 'POST', 'url' => $bill($rec['visible'], 'unmatch'), 'hidden' => $bill($rec['hidden'], 'unmatch'),
            'payload' => ['due_date' => $date]],
        'finance_delete_budget' => ['method' => 'DELETE', 'url' => '/api/v1/finance/budgets/'.$ctx['budget']['visible'], 'hidden' => '/api/v1/finance/budgets/'.$ctx['budget']['hidden'],
            'payload' => ['from_month' => '2026-03']],
        'finance_delete_recurring' => ['method' => 'DELETE', 'url' => '/api/v1/finance/recurring/'.$rec['visible'], 'hidden' => '/api/v1/finance/recurring/'.$rec['hidden'],
            'payload' => []],
        'finance_delete_transaction' => ['method' => 'DELETE', 'url' => '/api/v1/finance/transactions/'.$ctx['tx']['expense'], 'hidden' => '/api/v1/finance/transactions/'.$ctx['hidden']['expense'],
            'payload' => []],
        'finance_commit_import' => ['method' => 'POST', 'url' => "/api/v1/finance/import/{$commitDraft->id}/commit", 'hidden' => "/api/v1/finance/import/{$hiddenBatch}/commit",
            'payload' => ['include' => FinanceImportRow::query()->where('batch_id', $commitDraft->id)->pluck('id')->all()]],
        'finance_undo_import' => ['method' => 'POST', 'url' => "/api/v1/finance/import/{$undoBatch->id}/undo", 'hidden' => "/api/v1/finance/import/{$hiddenBatch}/undo",
            'payload' => []],
        'finance_discard_import' => ['method' => 'DELETE', 'url' => "/api/v1/finance/import/{$discardDraft->id}", 'hidden' => "/api/v1/finance/import/{$hiddenBatch}",
            'payload' => []],
        'finance_delete_category' => ['method' => 'DELETE', 'url' => '/api/v1/finance/categories/'.$ctx['category']['visible'], 'hidden' => null,
            'payload' => ['move_to' => $groceries]],
    ];
}

it('covers every finance capability of the registry with a read surface or a write request', function () {
    $ctx = fhApiScenario();
    $names = collect(app(CapabilityRegistry::class)->all())->filter(fn ($c) => $c->module?->value === 'finance');
    $reads = $names->filter(fn ($c) => $c->method === 'GET')->pluck('name')->sort()->values()->all();
    // Preview and stage are multipart uploads: their hidden-account and no-leak checks live in FinanceImportApiTest.
    $writes = $names->filter(fn ($c) => $c->method !== 'GET' && ! in_array($c->name, ['finance_preview_import', 'finance_stage_import'], true))->pluck('name')->sort()->values()->all();

    expect($names->count())->toBe(27)
        ->and(array_keys(fhApiWrites($ctx)))->toEqualCanonicalizing($writes)
        ->and(count(FinancePrivacy::apiSurfaces($ctx)))->toBeGreaterThanOrEqual(count($reads));
});

it('shows nothing of the hidden accounts in any API read: no canary, no hidden id, no IBAN pattern, identical before and after the hidden data exists', function () {
    $ctx = FinancePrivacy::scenario();
    FinancePrivacy::seedVisible($ctx);

    $before = FinancePrivacy::captureApi($this, $ctx['viewer'], $ctx);
    FinancePrivacy::seedHidden($ctx);
    $after = FinancePrivacy::captureApi($this, $ctx['viewer'], $ctx);

    expect($after)->not->toBeEmpty()->and($after)->toEqual($before);
    foreach ($after as $key => $body) {
        expect(str_starts_with($body, "200\n"))->toBeTrue("$key did not answer 200");
        $text = FinancePrivacy::scannable($body);
        foreach ([...FinancePrivacy::CANARY_NEEDLES, $ctx['hiddenAccount']->id] as $needle) {
            expect(str_contains($text, $needle))->toBeFalse("'$needle' in $key");
        }
        expect(preg_match('/\b[A-Z]{2}\d{2}[A-Z0-9]{10,30}\b/', $text))->toBe(0, "IBAN-like text in $key");
    }
    // Sanity: the visible data is really there.
    expect($after['api /api/v1/finance/accounts'])->toContain('Visible Account')
        ->and($after['api /api/v1/finance/transactions?month=2026-03'])->toContain('Pharmacy');
});

it('answers a hidden account as a filter, and a hidden record id on every id capability, exactly like a random id', function () {
    $ctx = fhApiScenario();
    $viewer = $ctx['viewer'];
    $send = function (string $method, string $url, array $payload) use ($viewer) {
        $r = $this->json($method, $url, $payload, fhApiFullHeaders($viewer));

        return $r->getStatusCode()."\n".$r->getContent();
    };

    // The import batch read: a hidden account's batch is the same 404 as an unknown id.
    expect($send('GET', "/api/v1/finance/import/{$ctx['hidden']['importDraft']}", []))
        ->toBe($send('GET', '/api/v1/finance/import/'.Str::uuid7(), []))
        ->and($send('GET', '/api/v1/finance/import/'.Str::uuid7(), []))->toStartWith("404\n");
    $foreign = FinanceImportBatch::query()->where('account_id', $ctx['account']->id)->where('user_id', $ctx['other']->id)->where('status', 'draft')->value('id');
    expect($send('GET', "/api/v1/finance/import/{$foreign}", []))->toStartWith("404\n");

    foreach (['finance/overview', 'finance/transactions', 'finance/recurring'] as $path) {
        expect($send('GET', "/api/v1/{$path}?account={$ctx['hiddenAccount']->id}", []))
            ->toBe($send('GET', "/api/v1/{$path}?account=".Str::uuid7(), []))
            ->and($send('GET', "/api/v1/{$path}?account=".Str::uuid7(), []))->toStartWith("404\n");
    }

    $checked = 0;
    foreach (fhApiWrites($ctx) as $name => $w) {
        if ($w['hidden'] === null) {
            continue;
        }
        $hidden = $send($w['method'], $w['hidden'], $w['payload']);
        $random = $send($w['method'], preg_replace('/[0-9a-f]{8}-[0-9a-f-]{27}/', (string) Str::uuid7(), $w['hidden']), $w['payload']);
        expect($hidden)->toBe($random, "hidden vs random id differ on $name")->and($hidden)->toStartWith("404\n");
        $checked++;
    }
    expect($checked)->toBe(12);

    // The hidden records are untouched.
    expect(DB::table('finance_transactions')->where('id', $ctx['hidden']['expense'])->value('note'))->toBeNull()
        ->and(DB::table('finance_recurring')->where('id', $ctx['recurring']['hidden'])->exists())->toBeTrue()
        ->and(DB::table('finance_budgets')->where('id', $ctx['budget']['hidden'])->exists())->toBeTrue();
});

it('issues only membership-scoped SELECTs from every finance read capability', function () {
    $ctx = fhApiScenario();

    $statements = [];
    DB::listen(function ($query) use (&$statements) {
        $statements[] = $query->sql;
    });
    $captured = FinancePrivacy::captureApi($this, $ctx['viewer'], $ctx);

    $finance = array_filter($statements, fn (string $s) => preg_match('/\bfinance_(accounts|transactions|recurring|recurring_matches)\b/', $s) === 1);
    expect($captured)->not->toBeEmpty()->and($finance)->not->toBeEmpty()
        ->and(FinancePrivacy::unscopedReads($statements))->toBe([]);
});

it('issues only membership-scoped mutations from every finance write capability', function () {
    $ctx = fhApiScenario();
    $viewer = $ctx['viewer'];

    $checked = 0;
    foreach (fhApiWrites($ctx) as $name => $w) {
        $exempt = in_array($name, ['finance_update_category', 'finance_delete_category'], true) ? FH_API_CATEGORY_EXEMPT : [];
        FinancePrivacy::assertScopedMutations(function () use ($w, $viewer) {
            $this->json($w['method'], $w['url'], $w['payload'], fhApiFullHeaders($viewer));
        }, $exempt);
        $checked++;
    }
    expect($checked)->toBe(18);
});
