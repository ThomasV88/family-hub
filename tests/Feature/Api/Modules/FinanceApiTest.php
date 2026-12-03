<?php

use App\Access\Preset;
use App\Api\ApiAccess;
use App\Api\ApiAccessMode;
use App\Models\FinanceAccount;
use App\Models\FinanceBudget;
use App\Models\FinanceCategory;
use App\Models\FinanceRecurring;
use App\Models\FinanceTransaction;
use App\Models\User;
use Tests\Support\ApiActor;

function fapiParent(): User
{
    return User::factory()->withPreset(Preset::Parent)->create();
}

function fapiRead(User $u): array
{
    return ApiActor::headers($u, ['finance:read']);
}

function fapiWrite(User $u, bool $delete = false): array
{
    return ApiActor::headers($u, $delete ? ['finance:read', 'finance:write', 'delete'] : ['finance:read', 'finance:write']);
}

function fapiNext(): void
{
    app('auth')->forgetGuards();
    app()->forgetScopedInstances();
}

test('a parent with finance:read sees overview, accounts, transactions, categories and recurring of their own accounts only, masked', function () {
    $user = fapiParent();
    $other = fapiParent();
    $mine = FinanceAccount::factory()->withMembers($user)->create(['name' => 'Household', 'opening_balance_minor' => 10000]);
    $hidden = FinanceAccount::factory()->withMembers($other)->create(['name' => 'ZxSecretAccount']);
    $tx = FinanceTransaction::factory()->onAccount($mine)->expense(2500)->create(['booked_on' => now()->format('Y-m').'-02', 'description' => 'Visible shop']);
    FinanceTransaction::factory()->onAccount($hidden)->expense(777777)->create(['booked_on' => now()->format('Y-m').'-02', 'description' => 'ZxSecretPayee']);
    FinanceRecurring::factory()->onAccount($mine)->create(['name' => 'Rent']);
    FinanceRecurring::factory()->onAccount($hidden)->create(['name' => 'ZxSecretRecurring']);
    $h = fapiRead($user);

    $bodies = [
        $accounts = $this->getJson('/api/v1/finance/accounts', $h)->assertOk(),
        $this->getJson('/api/v1/finance/overview', $h)->assertOk(),
        $txs = $this->getJson('/api/v1/finance/transactions', $h)->assertOk(),
        $this->getJson('/api/v1/finance/categories', $h)->assertOk(),
        $rec = $this->getJson('/api/v1/finance/recurring', $h)->assertOk(),
    ];

    expect($accounts->json('data'))->toHaveCount(1)
        ->and(array_keys($accounts->json('data.0')))->toBe(['id', 'name', 'type', 'currency', 'balance_minor'])
        ->and($accounts->json('data.0.balance_minor'))->toBe('7500')
        ->and(collect($txs->json('data'))->pluck('id')->all())->toBe([$tx->id])
        ->and(collect($rec->json('items'))->pluck('name')->all())->toBe(['Rent']);
    foreach ($bodies as $response) {
        $body = $response->getContent();
        expect($body)->not->toContain('ZxSecret')->not->toContain('777777')->not->toContain($hidden->id);
        expect(preg_match('/\b[A-Z]{2}\d{2}[A-Z0-9]{10,30}\b/', $body))->toBe(0);
        expect(strtolower($body))->not->toContain('iban')->not->toContain('account_number');
    }
});

test('an account the holder is not a member of is 404 as a filter, like an unknown one', function () {
    $user = fapiParent();
    $hidden = FinanceAccount::factory()->withMembers(fapiParent())->create();
    $h = fapiRead($user);

    $a = $this->getJson("/api/v1/finance/transactions?account={$hidden->id}", $h)->assertNotFound();
    $b = $this->getJson('/api/v1/finance/transactions?account='.fake()->uuid(), $h)->assertNotFound();
    expect($a->json())->toEqual($b->json());
    $this->getJson("/api/v1/finance/overview?account={$hidden->id}", $h)->assertNotFound();
    $this->getJson("/api/v1/finance/recurring?account={$hidden->id}", $h)->assertNotFound();
});

test('finance needs the finance scope and the live level: a todo token is refused, a child holding the scope is refused', function () {
    $user = fapiParent();
    $this->getJson('/api/v1/finance/accounts', ApiActor::headers($user, ['todo:read']))->assertForbidden()->assertJsonPath('error.code', 'insufficient_scope');
    $this->getJson('/api/v1/finance/overview', ApiActor::headers($user, ['todo:read', 'todo:write']))->assertForbidden()->assertJsonPath('error.code', 'insufficient_scope');

    fapiNext();
    $child = User::factory()->withPreset(Preset::Child)->create();
    foreach (['accounts', 'overview', 'transactions', 'categories', 'recurring'] as $path) {
        $this->getJson("/api/v1/finance/{$path}", fapiRead($child))->assertForbidden()->assertJsonPath('error.code', 'forbidden');
        fapiNext();
    }
});

test('the sensitive kill switch refuses finance while todo still works', function () {
    $user = fapiParent();
    $admin = User::factory()->admin()->create();
    app(ApiAccess::class)->set($admin, ApiAccessMode::SensitiveOff);
    fapiNext();

    $this->getJson('/api/v1/finance/accounts', fapiRead($user))->assertForbidden()->assertJsonPath('error.code', 'api_sensitive_disabled');
    fapiNext();
    $this->getJson('/api/v1/todo/tasks', ApiActor::headers($user, ['todo:read']))->assertOk();
});

test('finance calls use the sensitive limit: the 61st call in a minute on one token is 429', function () {
    $user = fapiParent();
    $h = fapiRead($user);

    for ($i = 1; $i <= 60; $i++) {
        $this->getJson('/api/v1/finance/categories', $h)->assertOk();
    }
    $limited = $this->getJson('/api/v1/finance/categories', $h);
    expect($limited->status())->toBe(429)->and($limited->json('error.code'))->toBe('too_many_requests');
});

test('a member records, edits and deletes a transaction; delete needs the delete grant', function () {
    $user = fapiParent();
    $account = FinanceAccount::factory()->withMembers($user)->create();
    $cat = FinanceCategory::factory()->create();
    $h = fapiWrite($user);

    $created = $this->postJson('/api/v1/finance/transactions', [
        'kind' => 'expense', 'amount' => '12,34', 'booked_on' => '2026-03-05', 'description' => 'Pharmacy',
        'account_id' => $account->id, 'category_id' => $cat->id,
    ], $h)->assertCreated()->assertJsonPath('amount_minor', '-1234')->assertJsonPath('category_id', $cat->id)->json();

    $this->patchJson("/api/v1/finance/transactions/{$created['id']}", ['amount' => '20', 'note' => 'n'], $h)
        ->assertOk()->assertJsonPath('amount_minor', '-2000')->assertJsonPath('note', 'n');

    // The account and kind are fixed after creation.
    $this->patchJson("/api/v1/finance/transactions/{$created['id']}", ['account_id' => $account->id], $h)->assertStatus(422);

    $this->deleteJson("/api/v1/finance/transactions/{$created['id']}", [], $h)->assertForbidden()->assertJsonPath('error.code', 'insufficient_scope');
    fapiNext();
    $this->deleteJson("/api/v1/finance/transactions/{$created['id']}", [], fapiWrite($user, true))->assertNoContent();
    expect(FinanceTransaction::find($created['id']))->toBeNull();
});

test('a transfer writes two legs; income needs a matching category kind; hidden accounts are refused like unknown ones', function () {
    $user = fapiParent();
    $a = FinanceAccount::factory()->withMembers($user)->create();
    $b = FinanceAccount::factory()->withMembers($user)->create();
    $hidden = FinanceAccount::factory()->withMembers(fapiParent())->create();
    $expenseCat = FinanceCategory::factory()->create();
    $h = fapiWrite($user);

    $this->postJson('/api/v1/finance/transactions', [
        'kind' => 'transfer', 'amount' => '50', 'booked_on' => '2026-03-05', 'from_account_id' => $a->id, 'to_account_id' => $b->id,
    ], $h)->assertCreated()->assertJsonPath('kind', 'transfer')->assertJsonPath('amount_minor', '5000');
    expect(FinanceTransaction::query()->where('kind', 'transfer')->count())->toBe(2);

    $this->postJson('/api/v1/finance/transactions', [
        'kind' => 'income', 'amount' => '5', 'booked_on' => '2026-03-05', 'description' => 'x', 'account_id' => $a->id, 'category_id' => $expenseCat->id,
    ], $h)->assertStatus(422);

    $x = $this->postJson('/api/v1/finance/transactions', ['kind' => 'expense', 'amount' => '5', 'booked_on' => '2026-03-05', 'description' => 'x', 'account_id' => $hidden->id], $h);
    $y = $this->postJson('/api/v1/finance/transactions', ['kind' => 'expense', 'amount' => '5', 'booked_on' => '2026-03-05', 'description' => 'x', 'account_id' => fake()->uuid()], $h);
    expect($x->status())->toBe(422)->and($x->json())->toEqual($y->json());
    expect(FinanceTransaction::query()->where('account_id', $hidden->id)->count())->toBe(0);

    $this->postJson('/api/v1/finance/transactions', ['kind' => 'expense', 'amount' => 'abc', 'booked_on' => '2026-03-05', 'description' => 'x', 'account_id' => $a->id], $h)
        ->assertStatus(422)->assertJsonPath('error.code', 'validation_failed');
});

test('categories: create, rename, delete with move_to needing the delete grant', function () {
    $user = fapiParent();
    $h = fapiWrite($user);
    $target = FinanceCategory::factory()->create();

    $cat = $this->postJson('/api/v1/finance/categories', ['kind' => 'expense', 'name' => 'Pets'], $h)->assertCreated()->assertJsonPath('name', 'Pets')->json();
    $this->postJson('/api/v1/finance/categories', ['kind' => 'expense', 'name' => 'pets'], $h)->assertStatus(422);
    $this->patchJson("/api/v1/finance/categories/{$cat['id']}", ['name' => 'Animals'], $h)->assertOk()->assertJsonPath('name', 'Animals');
    $this->deleteJson("/api/v1/finance/categories/{$cat['id']}", ['move_to' => $target->id], $h)->assertForbidden();
    fapiNext();
    $this->deleteJson("/api/v1/finance/categories/{$cat['id']}", ['move_to' => $target->id], fapiWrite($user, true))->assertNoContent();
    expect(FinanceCategory::find($cat['id']))->toBeNull();
});

test('budgets: create, change from a month, end it', function () {
    $user = fapiParent();
    FinanceAccount::factory()->withMembers($user)->create();
    $cat = FinanceCategory::factory()->create();
    $h = fapiWrite($user, true);

    $budget = $this->postJson('/api/v1/finance/budgets', ['category_id' => $cat->id, 'currency' => 'EUR', 'amount' => '250', 'from_month' => '2026-03'], $h)
        ->assertCreated()->assertJsonPath('limit_minor', '25000')->json();
    $this->patchJson("/api/v1/finance/budgets/{$budget['id']}", ['amount' => '300', 'from_month' => '2026-03'], $h)->assertOk()->assertJsonPath('limit_minor', '30000');
    $this->patchJson("/api/v1/finance/budgets/{$budget['id']}", ['amount' => '300', 'from_month' => '2026-03', 'currency' => 'EUR'], $h)->assertStatus(422);
    $this->deleteJson("/api/v1/finance/budgets/{$budget['id']}", ['from_month' => '2026-03'], $h)->assertNoContent();
    expect(FinanceBudget::find($budget['id']))->toBeNull();
});

test('recurring payments and bills: create, record, match, unmatch, delete', function () {
    $user = fapiParent();
    $account = FinanceAccount::factory()->withMembers($user)->create();
    $h = fapiWrite($user, true);
    $today = now((string) config('family.timezone'))->toDateString();

    $rec = $this->postJson('/api/v1/finance/recurring', [
        'account_id' => $account->id, 'name' => 'Internet', 'amount' => '30', 'starts_on' => $today, 'recurrence' => ['kind' => 'monthly_day'],
    ], $h)->assertCreated()->assertJsonPath('expected_minor', '3000')->json();
    $this->patchJson("/api/v1/finance/recurring/{$rec['id']}", ['amount' => '35'], $h)->assertOk()->assertJsonPath('expected_minor', '3500');

    $paid = $this->postJson("/api/v1/finance/recurring/{$rec['id']}/bills/record", ['due_date' => $today], $h)->assertCreated()->assertJsonPath('amount_minor', '-3500')->json();
    expect($paid['matched_recurring_name'] ?? $paid['match']['recurring_name'] ?? null)->toBe('Internet');
    $this->postJson("/api/v1/finance/recurring/{$rec['id']}/bills/unmatch", ['due_date' => $today], $h)->assertOk()->assertJsonPath('status', fn ($s) => $s !== 'paid');
    $this->postJson("/api/v1/finance/recurring/{$rec['id']}/bills/match", ['due_date' => $today, 'transaction_id' => $paid['id']], $h)->assertOk()->assertJsonPath('match.transaction_id', $paid['id']);
    $this->postJson("/api/v1/finance/recurring/{$rec['id']}/bills/record", ['due_date' => '2001-01-01'], $h)->assertNotFound();

    $this->deleteJson("/api/v1/finance/recurring/{$rec['id']}", [], $h)->assertNoContent();
    expect(FinanceRecurring::find($rec['id']))->toBeNull();
});

test('hidden ids answer 404 exactly like random ids on every id route', function () {
    $user = fapiParent();
    $other = fapiParent();
    $hiddenAccount = FinanceAccount::factory()->withMembers($other)->create();
    $tx = FinanceTransaction::factory()->onAccount($hiddenAccount)->expense(100)->create(['booked_on' => '2026-03-03']);
    $rec = FinanceRecurring::factory()->onAccount($hiddenAccount)->create();
    $h = fapiWrite($user, true);
    $random = fake()->uuid();

    $pairs = [
        ['patch', '/api/v1/finance/transactions/%s', ['description' => 'x']],
        ['delete', '/api/v1/finance/transactions/%s', []],
        ['patch', '/api/v1/finance/recurring/%s', ['name' => 'x']],
        ['delete', '/api/v1/finance/recurring/%s', []],
        ['post', '/api/v1/finance/recurring/%s/bills/record', ['due_date' => '2027-01-01']],
        ['post', '/api/v1/finance/recurring/%s/bills/unmatch', ['due_date' => '2027-01-01']],
    ];
    foreach ($pairs as [$method, $uri, $data]) {
        $hiddenId = str_contains($uri, 'transactions') ? $tx->id : $rec->id;
        $a = $this->{$method.'Json'}(sprintf($uri, $hiddenId), $data, $h);
        $b = $this->{$method.'Json'}(sprintf($uri, $random), $data, $h);
        expect($a->status())->toBe(404)->and($a->json())->toEqual($b->json());
    }
    expect(FinanceTransaction::find($tx->id))->not->toBeNull()->and(FinanceRecurring::find($rec->id))->not->toBeNull();
});
