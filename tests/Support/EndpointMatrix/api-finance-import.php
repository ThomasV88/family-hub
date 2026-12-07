<?php

use App\Models\FinanceAccount;
use App\Models\FinanceImportBatch;
use App\Models\FinanceImportRow;
use Illuminate\Http\UploadedFile;

// REST API rows for the finance CSV import wizard (plan 17-26; real Bearer tokens per role, see EndpointMatrixTest).
// Only the parent preset holds Finance at Edit; child, grandparent, guest preset and the member without grants hold none (403),
// the admin has no module grant (403). Undo and discard are destructive: their tokens carry the delete grant.

$fimpFixture = fn (): UploadedFile => UploadedFile::fake()->createWithContent(
    'statement.csv',
    (string) file_get_contents(dirname(__DIR__, 2).'/fixtures/finance/statement-sk-windows1250.csv'),
);
$fimpSettings = [
    'delimiter' => ';', 'encoding' => 'WINDOWS-1250', 'decimalSeparator' => ',', 'groupingSeparator' => ' ',
    'dateFormat' => 'd.m.Y', 'headerRow' => 4, 'amountMode' => 'single',
    'columns' => [
        'date' => ['name' => 'Dátum', 'index' => 0],
        'description' => ['name' => 'Popis', 'index' => 1],
        'counterparty' => ['name' => 'Protistrana', 'index' => 2],
        'amount' => ['name' => 'Suma', 'index' => 3],
        'currency' => ['name' => 'Mena', 'index' => 4],
    ],
];
$fimpBatch = fn (bool $committed = false) => function (array $users) use ($committed): array {
    $factory = FinanceImportBatch::factory()->forAccount(FinanceAccount::factory()->withMembers($users['parent'])->create(), $users['parent']);

    return ['batch' => ($committed ? $factory->committed()->create() : $factory->withRows(2, 'Matrix import row')->create())->id];
};

$fimp = fn (int $ok) => ['guest' => 401, 'admin' => 403, 'parent' => $ok, 'child' => 403, 'grandparent' => 403, 'guestPreset' => 403, 'noGrants' => 403];
$write = ['finance:write'];
$delete = ['finance:write', 'delete'];

return [
    'api.finance_get_import_options' => ['method' => 'GET', 'uri' => '/api/v1/finance/import', 'auth' => 'bearer', 'scopes' => $write, 'expect' => $fimp(200)],
    'api.finance_preview_import' => [
        'method' => 'POST', 'uri' => '/api/v1/finance/import/preview', 'auth' => 'bearer', 'scopes' => $write,
        'data' => fn (array $users): array => ['file' => $fimpFixture()], 'expect' => $fimp(200),
    ],
    'api.finance_stage_import' => [
        'method' => 'POST', 'uri' => '/api/v1/finance/import', 'auth' => 'bearer', 'scopes' => $write,
        'data' => fn (array $users): array => [
            'file' => $fimpFixture(),
            'account_id' => FinanceAccount::factory()->withMembers($users['parent'])->create()->id,
            'settings' => $fimpSettings,
        ],
        'expect' => $fimp(201),
    ],
    'api.finance_get_import' => ['method' => 'GET', 'uri' => '/api/v1/finance/import/{batch}', 'auth' => 'bearer', 'scopes' => $write, 'params' => $fimpBatch(), 'expect' => $fimp(200)],
    'api.finance_commit_import' => [
        'method' => 'POST', 'uri' => '/api/v1/finance/import/{batch}/commit', 'auth' => 'bearer', 'scopes' => $write,
        'params' => $fimpBatch(),
        'data' => fn (array $users, array $params): array => ['include' => FinanceImportRow::query()->where('batch_id', $params['batch'])->pluck('id')->all()],
        'expect' => $fimp(200),
    ],
    'api.finance_undo_import' => ['method' => 'POST', 'uri' => '/api/v1/finance/import/{batch}/undo', 'auth' => 'bearer', 'scopes' => $delete, 'params' => $fimpBatch(true), 'expect' => $fimp(200)],
    'api.finance_discard_import' => ['method' => 'DELETE', 'uri' => '/api/v1/finance/import/{batch}', 'auth' => 'bearer', 'scopes' => $delete, 'params' => $fimpBatch(), 'expect' => $fimp(204)],
];
