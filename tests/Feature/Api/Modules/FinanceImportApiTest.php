<?php

use App\Access\Preset;
use App\Api\ApiAccess;
use App\Api\ApiAccessMode;
use App\Models\AuditEntry;
use App\Models\FinanceAccount;
use App\Models\FinanceCategory;
use App\Models\FinanceImportBatch;
use App\Models\FinanceTransaction;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Factories\FinanceImportProfileFactory;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\Support\ApiActor;

/*
 * The bank CSV import wizard over the API (plan 17-26): the whole flow with a real windows-1250 statement, the hidden
 * account and foreign batch 404s, the delete grant on undo and discard, the web limits, the kill switch, and no content
 * in the audit rows or the logs.
 */
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-01-10 09:00', config('family.timezone')));
});

function fimpParent(): User
{
    return User::factory()->withPreset(Preset::Parent)->create();
}

/** @return array<string, string> a fresh token (no per-token throttle carry-over) */
function fimpHeaders(User $u, bool $delete = false): array
{
    app('auth')->forgetGuards();
    app()->forgetScopedInstances();

    return ApiActor::headers($u, $delete ? ['finance:write', 'delete'] : ['finance:write']);
}

function fimpFile(): UploadedFile
{
    return UploadedFile::fake()->createWithContent('statement.csv', (string) file_get_contents(dirname(__DIR__, 3).'/fixtures/finance/statement-sk-windows1250.csv'));
}

/** @return array<string, mixed> */
function fimpStageData(FinanceAccount $account): array
{
    return ['file' => fimpFile(), 'account_id' => $account->id, 'settings' => FinanceImportProfileFactory::skSettings()];
}

test('a parent runs the whole import over the API: options, preview, stage, review, commit, undo', function () {
    $user = fimpParent();
    $account = FinanceAccount::factory()->withMembers($user)->create(['name' => 'Main']);
    FinanceAccount::factory()->withMembers(fimpParent())->create(['name' => 'ZxSecretAccount']);

    $options = $this->getJson('/api/v1/finance/import', fimpHeaders($user))->assertOk();
    expect(collect($options->json('accounts'))->pluck('id')->all())->toBe([$account->id])
        ->and(array_keys($options->json('accounts.0')))->toBe(['id', 'name', 'currency'])
        ->and($options->json('limits.max_bytes'))->toBe((int) config('finance.import.max_bytes'))
        ->and($options->json('delimiters'))->toBe(config('finance.import.delimiters'))
        ->and($options->getContent())->not->toContain('ZxSecretAccount');

    // The windows-1250 file decodes: the Slovak header survives, the delimiter is guessed, the preamble is skipped.
    $preview = $this->post('/api/v1/finance/import/preview', ['file' => fimpFile()], fimpHeaders($user))->assertOk();
    expect($preview->json('encoding'))->toBe('WINDOWS-1250')
        ->and($preview->json('delimiter'))->toBe(';')
        ->and($preview->json('header_row'))->toBe(4)
        ->and($preview->json('headers'))->toBe(['Dátum', 'Popis', 'Protistrana', 'Suma', 'Mena'])
        ->and($preview->json('record_count'))->toBe(9)
        ->and($preview->json('sample.0.1'))->toBe('Zaplatené nájomné')
        ->and(count($preview->json('sample')))->toBe(5);

    $staged = $this->post('/api/v1/finance/import', fimpStageData($account), fimpHeaders($user))->assertCreated();
    $id = $staged->json('batch_id');
    expect(Str::isUuid($id))->toBeTrue();

    $batch = $this->getJson("/api/v1/finance/import/{$id}", fimpHeaders($user))->assertOk();
    expect($batch->json('status'))->toBe('draft')
        ->and($batch->json('account_id'))->toBe($account->id)
        ->and($batch->json('counts.total'))->toBe(9)
        ->and($batch->json('counts.new'))->toBe(7)
        ->and($batch->json('counts.invalid'))->toBe(2)
        ->and($batch->json('rows.0'))->toHaveKeys(['id', 'row_no', 'booked_on', 'amount_minor', 'description', 'counterparty', 'state', 'include'])
        ->and($batch->json('rows.0.amount_minor'))->toBe('-45000')
        ->and($batch->json('rows.0.booked_on'))->toBe('2026-01-05')
        ->and($batch->json('rows.0.description'))->toBe('Zaplatené nájomné')
        ->and($batch->getContent())->not->toContain('hash');
    $newIds = collect($batch->json('rows'))->where('state', 'new')->pluck('id')->values()->all();
    $category = FinanceCategory::query()->where('default_key', 'groceries')->value('id');
    $rowId = collect($batch->json('rows'))->firstWhere('description', 'Nákup Żabka Łódź')['id'];

    $committed = $this->postJson("/api/v1/finance/import/{$id}/commit", ['include' => $newIds, 'categories' => [$rowId => $category]], fimpHeaders($user))->assertOk();
    expect($committed->json('status'))->toBe('committed')
        ->and($committed->json('result.added'))->toBe(7)
        ->and($committed->json('rows'))->toBe([])
        ->and(FinanceTransaction::query()->where('account_id', $account->id)->count())->toBe(7)
        ->and(FinanceTransaction::query()->where('account_id', $account->id)->where('category_id', $category)->count())->toBe(1);

    // A second commit of the same batch is a conflict and creates nothing.
    $this->postJson("/api/v1/finance/import/{$id}/commit", ['include' => $newIds], fimpHeaders($user))->assertStatus(409)->assertJsonPath('error.code', 'conflict');
    expect(FinanceTransaction::query()->where('account_id', $account->id)->count())->toBe(7);

    $undone = $this->postJson("/api/v1/finance/import/{$id}/undo", [], fimpHeaders($user, true))->assertOk();
    expect($undone->json('status'))->toBe('undone')
        ->and(FinanceTransaction::query()->where('account_id', $account->id)->count())->toBe(0);
    $this->postJson("/api/v1/finance/import/{$id}/undo", [], fimpHeaders($user, true))->assertOk()->assertJsonPath('status', 'undone');

    // The options now list the batch in the history.
    expect(collect($this->getJson('/api/v1/finance/import', fimpHeaders($user))->json('history'))->pluck('id')->all())->toBe([$id]);
});

test('a saved profile stages like the web and settings may be sent as a JSON string', function () {
    $user = fimpParent();
    $account = FinanceAccount::factory()->withMembers($user)->create();
    $profile = FinanceImportProfileFactory::new()->create();

    $a = $this->post('/api/v1/finance/import', ['file' => fimpFile(), 'account_id' => $account->id, 'profile_id' => $profile->id], fimpHeaders($user))->assertCreated();
    $b = $this->post('/api/v1/finance/import', ['file' => fimpFile(), 'account_id' => $account->id, 'settings' => json_encode(FinanceImportProfileFactory::skSettings())], fimpHeaders($user))->assertCreated();
    expect($a->json('batch_id'))->not->toBe($b->json('batch_id'));
});

test('an account the holder is not a member of is the same 404 as an unknown one and stages nothing', function () {
    $user = fimpParent();
    $hidden = FinanceAccount::factory()->withMembers(fimpParent())->create();

    $a = $this->post('/api/v1/finance/import', fimpStageData($hidden), fimpHeaders($user))->assertNotFound();
    $unknown = fimpStageData($hidden);
    $unknown['account_id'] = (string) Str::uuid();
    $b = $this->post('/api/v1/finance/import', $unknown, fimpHeaders($user))->assertNotFound();

    expect($a->json())->toEqual($b->json())->and(FinanceImportBatch::query()->count())->toBe(0);
});

test('a hidden batch, another member\'s draft and an unknown id are one 404 on get, commit, undo and discard', function () {
    $user = fimpParent();
    $other = fimpParent();
    $mine = FinanceAccount::factory()->withMembers($user, $other)->create();
    $hiddenAccount = FinanceAccount::factory()->withMembers($other)->create();
    $hiddenBatch = FinanceImportBatch::factory()->forAccount($hiddenAccount, $other)->withRows(1, 'ZxSecretRow')->create();
    $foreignDraft = FinanceImportBatch::factory()->forAccount($mine, $other)->withRows(1, 'ZxSecretDraft')->create();
    $foreignCommitted = FinanceImportBatch::factory()->forAccount($hiddenAccount, $other)->committed()->create();
    $unknown = (string) Str::uuid();

    foreach ([$hiddenBatch->id, $foreignDraft->id, $foreignCommitted->id, $unknown] as $id) {
        $responses = [
            $this->getJson("/api/v1/finance/import/{$id}", fimpHeaders($user)),
            $this->postJson("/api/v1/finance/import/{$id}/commit", ['include' => [(string) Str::uuid()]], fimpHeaders($user)),
            $this->postJson("/api/v1/finance/import/{$id}/undo", [], fimpHeaders($user, true)),
            $this->deleteJson("/api/v1/finance/import/{$id}", [], fimpHeaders($user, true)),
        ];
        foreach ($responses as $r) {
            $r->assertNotFound();
            expect($r->json())->toEqual(['error' => ['code' => 'not_found', 'message' => $r->json('error.message')]])
                ->and($r->getContent())->not->toContain('ZxSecret');
        }
    }
    expect(FinanceImportBatch::query()->count())->toBe(3);
});

test('undo and discard need the delete grant, and a draft cannot be undone nor a committed batch discarded', function () {
    $user = fimpParent();
    $account = FinanceAccount::factory()->withMembers($user)->create();
    $draft = FinanceImportBatch::factory()->forAccount($account, $user)->withRows(1)->create();
    $committed = FinanceImportBatch::factory()->forAccount($account, $user)->committed()->create();

    $this->postJson("/api/v1/finance/import/{$committed->id}/undo", [], fimpHeaders($user))->assertForbidden()->assertJsonPath('error.code', 'insufficient_scope');
    $this->deleteJson("/api/v1/finance/import/{$draft->id}", [], fimpHeaders($user))->assertForbidden()->assertJsonPath('error.code', 'insufficient_scope');
    expect(FinanceImportBatch::query()->whereKey($draft->id)->exists())->toBeTrue()
        ->and(FinanceImportBatch::query()->find($committed->id)->status)->toBe('committed');

    $this->postJson("/api/v1/finance/import/{$draft->id}/undo", [], fimpHeaders($user, true))->assertNotFound();
    $this->deleteJson("/api/v1/finance/import/{$committed->id}", [], fimpHeaders($user, true))->assertNotFound();
    $this->deleteJson("/api/v1/finance/import/{$draft->id}", [], fimpHeaders($user, true))->assertNoContent();
    expect(FinanceImportBatch::query()->whereKey($draft->id)->exists())->toBeFalse();
});

test('the web upload checks apply: encoding, binary, size, extension, row limit, empty and a bad mapping', function () {
    $user = fimpParent();
    $account = FinanceAccount::factory()->withMembers($user)->create();
    $post = fn (string $url, array $data) => $this->post($url, $data, fimpHeaders($user));

    $binary = UploadedFile::fake()->createWithContent('x.csv', "a;b\x00\x01\x02;c\n1;2;3\n");
    expect($post('/api/v1/finance/import/preview', ['file' => $binary])->assertStatus(422)->json('error.errors'))->toBe(['file.binary']);

    $txt = UploadedFile::fake()->createWithContent('x.pdf', 'a;b');
    $post('/api/v1/finance/import/preview', ['file' => $txt])->assertStatus(422);
    $post('/api/v1/finance/import/preview', [])->assertStatus(422);

    expect($post('/api/v1/finance/import/preview', ['file' => UploadedFile::fake()->create('big.csv', 3000)])->assertStatus(422)->json('error.errors'))->toBe(['file.too_large']);

    $header = "Date;Description;Amount\n";
    config(['finance.import.max_rows' => 3]);
    $rows = UploadedFile::fake()->createWithContent('rows.csv', $header.str_repeat("2026-01-05;Shop;-1,00\n", 6));
    expect($post('/api/v1/finance/import/preview', ['file' => $rows])->assertStatus(422)->json('error.errors'))->toBe(['file.too_many_rows']);
    config(['finance.import.max_rows' => 50]);

    $empty = UploadedFile::fake()->createWithContent('empty.csv', $header);
    expect($post('/api/v1/finance/import/preview', ['file' => $empty])->assertStatus(422)->json('error.errors'))->toBe(['file.empty']);

    $stage = fimpStageData($account);
    $stage['settings'] = ['delimiter' => 'x'];
    expect($post('/api/v1/finance/import', $stage)->assertStatus(422)->json('error.errors'))->toBe(['settings.imp.err_profile']);
    $stage = fimpStageData($account);
    $stage['file'] = UploadedFile::fake()->createWithContent('x.pdf', 'a;b');
    $post('/api/v1/finance/import', $stage)->assertStatus(422);
    expect(FinanceImportBatch::query()->count())->toBe(0);
});

test('every import capability obeys the sensitive kill switch and needs finance:write', function () {
    $user = fimpParent();
    $admin = User::factory()->admin()->create();
    $account = FinanceAccount::factory()->withMembers($user)->create();
    $batch = FinanceImportBatch::factory()->forAccount($account, $user)->withRows(1)->create();

    $calls = fn (array $h) => [
        $this->getJson('/api/v1/finance/import', $h),
        $this->post('/api/v1/finance/import/preview', ['file' => fimpFile()], $h),
        $this->post('/api/v1/finance/import', fimpStageData($account), $h),
        $this->getJson("/api/v1/finance/import/{$batch->id}", $h),
        $this->postJson("/api/v1/finance/import/{$batch->id}/commit", ['include' => [(string) Str::uuid()]], $h),
    ];
    foreach ($calls(ApiActor::headers($user, ['finance:read'])) as $r) {
        $r->assertForbidden()->assertJsonPath('error.code', 'insufficient_scope');
        app('auth')->forgetGuards();
        app()->forgetScopedInstances();
    }

    app(ApiAccess::class)->set($admin, ApiAccessMode::SensitiveOff);
    foreach ($calls(ApiActor::headers($user, ['finance:write'])) as $r) {
        $r->assertForbidden()->assertJsonPath('error.code', 'api_sensitive_disabled');
        app('auth')->forgetGuards();
        app()->forgetScopedInstances();
    }
    expect(FinanceImportBatch::query()->count())->toBe(1);
});

test('the web per-user limits apply: 30 previews, then 429', function () {
    $user = fimpParent();
    $file = fn () => UploadedFile::fake()->createWithContent('a.csv', "Date;Description;Amount\n2026-01-05;Shop;-1,00\n");

    for ($i = 0; $i < 30; $i++) {
        $this->post('/api/v1/finance/import/preview', ['file' => $file()], fimpHeaders($user))->assertOk();
    }
    $r = $this->post('/api/v1/finance/import/preview', ['file' => $file()], fimpHeaders($user))->assertStatus(429);
    expect($r->json('error.code'))->toBe('too_many_requests')->and($r->headers->get('Retry-After'))->not->toBeNull();
});

test('audit rows and log files hold ids only: no description, amount, file name or counterparty', function () {
    $logFile = storage_path('logs/finance-import-api-scan.log');
    File::delete($logFile);
    config(['logging.default' => 'single', 'logging.channels.single.path' => $logFile, 'logging.channels.single.level' => 'debug']);

    $user = fimpParent();
    $account = FinanceAccount::factory()->withMembers($user)->create();
    $marker = 'ZxImpMarker'.bin2hex(random_bytes(5));
    $csv = "Date;Description;Counterparty;Amount\n2026-01-05;{$marker} desc;{$marker} cp;-98765,43\n";
    $settings = ['delimiter' => ';', 'encoding' => 'UTF-8', 'decimalSeparator' => ',', 'groupingSeparator' => null, 'dateFormat' => 'Y-m-d', 'headerRow' => 1, 'amountMode' => 'single', 'columns' => [
        'date' => ['name' => 'Date', 'index' => 0], 'description' => ['name' => 'Description', 'index' => 1],
        'counterparty' => ['name' => 'Counterparty', 'index' => 2], 'amount' => ['name' => 'Amount', 'index' => 3],
    ], 'indicatorExpense' => [], 'indicatorIncome' => []];
    $file = fn () => UploadedFile::fake()->createWithContent($marker.'-statement.csv', $csv);

    $this->post('/api/v1/finance/import/preview', ['file' => $file()], fimpHeaders($user))->assertOk();
    $id = $this->post('/api/v1/finance/import', ['file' => $file(), 'account_id' => $account->id, 'settings' => $settings], fimpHeaders($user))->assertCreated()->json('batch_id');
    $rowId = $this->getJson("/api/v1/finance/import/{$id}", fimpHeaders($user))->assertOk()->json('rows.0.id');
    $this->postJson("/api/v1/finance/import/{$id}/commit", ['include' => [$rowId]], fimpHeaders($user))->assertOk();
    $this->postJson("/api/v1/finance/import/{$id}/undo", [], fimpHeaders($user, true))->assertOk();

    $audit = AuditEntry::query()->get()->map(fn ($e) => json_encode($e->toArray()))->implode("\n");
    $calls = AuditEntry::query()->get()->filter(fn ($e) => str_starts_with((string) ($e->meta['capability'] ?? ''), 'finance_') && str_ends_with((string) $e->meta['capability'], '_import'));
    expect($calls->count())->toBeGreaterThanOrEqual(5)
        ->and($audit)->not->toContain($marker)->not->toContain('98765')
        ->and($calls->where('meta.capability', 'finance_commit_import')->first()->meta['record'])->toBe($id);
    $logs = is_file($logFile) ? (string) file_get_contents($logFile) : '';
    expect($logs)->not->toContain($marker)->not->toContain('98765');
    File::delete($logFile);
});
