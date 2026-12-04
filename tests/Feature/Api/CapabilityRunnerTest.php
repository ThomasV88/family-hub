<?php

use App\Access\AccessLevel;
use App\Access\Module;
use App\Access\Preset;
use App\Api\ApiAccess;
use App\Api\ApiAccessMode;
use App\Api\ApiContext;
use App\Api\Capability;
use App\Api\CapabilityRunner;
use App\Api\ConsentAudit;
use App\Audit\AuditLogger;
use App\Models\ApiGrant;
use App\Models\AuditEntry;
use App\Models\ModulePermission;
use App\Models\User;
use Tests\Support\Api\FakeHandler;
use Tests\Support\Api\ThrowingHandler;
use Tests\Support\FailingAuditLogger;

beforeEach(fn () => FakeHandler::reset());

/** @param  array<string, mixed>  $over */
function crCap(array $over = []): Capability
{
    return new Capability(...[
        'name' => 'todo_list_tasks',
        'module' => Module::Todo,
        'method' => 'GET',
        'uri' => 'tasks',
        'scopes' => ['todo:read'],
        'level' => AccessLevel::View,
        'handler' => FakeHandler::class,
        'description' => 'test',
        ...$over,
    ]);
}

/** @param  list<string>  $scopes */
function crCtx(User $user, array $scopes): ApiContext
{
    $grant = ApiGrant::factory()->create(['user_id' => $user->id, 'scopes' => $scopes]);

    return new ApiContext($grant, 'tid', $scopes, 'personal');
}

function crRun(Capability $cap, User $user, ApiContext $ctx, array $input = [], array $params = []): array
{
    return app(CapabilityRunner::class)->run($cap, $user, $ctx, $input, $params);
}

function crParent(): User
{
    return User::factory()->withPreset(Preset::Parent)->create(['locale' => 'en']);
}

function crOutcomes(): array
{
    return AuditEntry::where('event', 'api_call')->orderBy('id')->get()->map(fn ($r) => $r->meta['outcome'])->all();
}

test('a read capability runs, with the audit row written before the handler', function () {
    $user = crParent();
    $r = crRun(crCap(), $user, crCtx($user, ['todo:read']));

    expect($r['status'])->toBe(200)->and($r['body']['ok'])->toBeTrue()
        ->and(FakeHandler::$runs)->toBe(1)
        ->and(FakeHandler::$auditRowsWhenRun)->toBe(1)
        ->and(crOutcomes())->toBe(['allowed']);
    $row = AuditEntry::where('event', 'api_call')->sole();
    expect($row->meta)->toMatchArray(['via' => 'rest', 'client' => 'personal', 'capability' => 'todo_list_tasks', 'outcome' => 'allowed'])
        ->and($row->module->value ?? $row->module)->toBe('todo');
});

test('a missing scope is refused with the scope list and audited', function () {
    $user = crParent();
    $r = crRun(crCap(), $user, crCtx($user, ['shopping:read']));

    expect($r['status'])->toBe(403)->and($r['body']['error']['code'])->toBe('insufficient_scope')
        ->and($r['headers']['WWW-Authenticate'])->toBe('Bearer error="insufficient_scope", scope="todo:read"')
        ->and(FakeHandler::$runs)->toBe(0)->and(crOutcomes())->toBe(['denied_scope']);
});

test('a destructive capability needs the delete scope', function () {
    $user = crParent();
    $cap = crCap(['name' => 'todo_delete_task', 'method' => 'DELETE', 'scopes' => ['todo:write'], 'level' => AccessLevel::Edit, 'destructive' => true]);

    $r = crRun($cap, $user, crCtx($user, ['todo:write']));
    expect($r['status'])->toBe(403)->and($r['headers']['WWW-Authenticate'])->toContain('todo:write delete')->and(FakeHandler::$runs)->toBe(0);

    $ok = crRun($cap, $user, crCtx($user, ['todo:write', 'delete']));
    expect($ok['status'])->toBe(200)->and(FakeHandler::$runs)->toBe(1);
});

test('the scope alone is not enough: the member level is checked live', function (User $user) {
    $r = crRun(crCap(['module' => Module::Health, 'scopes' => ['health:read']]), $user, crCtx($user, ['health:read']));
    expect($r['status'])->toBe(403)->and($r['body']['error']['code'])->toBe('forbidden')
        ->and(FakeHandler::$runs)->toBe(0)->and(crOutcomes())->toBe(['denied_level']);
})->with([
    'level none' => fn () => crParent(),
    'admin without grants' => fn () => User::factory()->admin()->create(),
]);

test('view level cannot run an edit capability', function () {
    $user = User::factory()->withPreset(Preset::Guest)->create();
    $cap = crCap(['scopes' => ['todo:write'], 'level' => AccessLevel::Edit, 'method' => 'POST']);

    $r = crRun($cap, $user, crCtx($user, ['todo:write']));
    expect($r['status'])->toBe(403)->and(crOutcomes())->toBe(['denied_level']);
});

test('secondary modules are checked as well', function () {
    $user = User::factory()->withPreset(Preset::Parent)->withGrant(Module::Shopping, AccessLevel::View)->create();
    $cap = crCap(['scopes' => ['todo:write'], 'level' => AccessLevel::Edit, 'secondaryModules' => ['shopping' => AccessLevel::Edit]]);

    expect(crRun($cap, $user, crCtx($user, ['todo:write']))['status'])->toBe(403);

    ModulePermission::where('user_id', $user->id)->where('module', 'shopping')->update(['level' => AccessLevel::Edit]);
    app()->forgetScopedInstances();
    expect(crRun($cap, $user, crCtx($user, ['todo:write']))['status'])->toBe(200);
});

test('lowering a level takes effect on the very next run with the same token', function () {
    $user = crParent();
    $cap = crCap(['scopes' => ['todo:write'], 'level' => AccessLevel::Edit, 'method' => 'POST']);
    $ctx = crCtx($user, ['todo:write']);

    expect(crRun($cap, $user, $ctx)['status'])->toBe(200);

    ModulePermission::where('user_id', $user->id)->where('module', 'todo')->update(['level' => AccessLevel::View]);
    app()->forgetScopedInstances();

    expect(crRun($cap, $user, $ctx)['status'])->toBe(403);
});

test('invalid input gives 422, never runs the handler and never echoes the value', function () {
    $user = crParent();
    $cap = crCap(['method' => 'POST', 'scopes' => ['todo:write'], 'level' => AccessLevel::Edit, 'rules' => ['title' => ['required', 'string', 'max:5']]]);

    $r = crRun($cap, $user, crCtx($user, ['todo:write']), ['title' => 'SECRET-MARKER-VALUE']);

    expect($r['status'])->toBe(422)->and($r['body']['error']['code'])->toBe('validation_failed')
        ->and($r['body']['error']['errors'])->toBe(['title.max'])
        ->and(json_encode($r))->not->toContain('SECRET-MARKER-VALUE')
        ->and(FakeHandler::$runs)->toBe(0)->and(crOutcomes())->toBe(['invalid']);
    expect(json_encode(AuditEntry::all()))->not->toContain('SECRET-MARKER-VALUE');
});

test('route params are typed and an untyped one is a 404', function () {
    $user = crParent();
    $cap = crCap(['params' => ['task' => 'int'], 'auditIds' => ['task' => 'record']]);
    $ctx = crCtx($user, ['todo:read']);

    $ok = crRun($cap, $user, $ctx, [], ['task' => '12']);
    expect($ok['body']['input']['task'])->toBe(12);
    expect(AuditEntry::where('event', 'api_call')->latest('id')->first()->meta['record'])->toBe(12);

    $bad = crRun($cap, $user, $ctx, [], ['task' => '1 OR 1=1']);
    expect($bad['status'])->toBe(404)->and(FakeHandler::$runs)->toBe(1);
});

test('a failing audit write stops the call before the handler', function () {
    $user = crParent();
    $ctx = crCtx($user, ['todo:read']);
    $this->app->instance(AuditLogger::class, new FailingAuditLogger);
    app()->forgetScopedInstances();

    expect(fn () => crRun(crCap(), $user, $ctx))->toThrow(RuntimeException::class, 'audit write failed');
    expect(FakeHandler::$runs)->toBe(0);
});

test('handler exceptions map to stable codes and never leak their message', function (string $what, int $status, string $code) {
    $user = crParent();
    $cap = crCap(['handler' => ThrowingHandler::class, 'rules' => ['what' => ['required']]]);

    $r = crRun($cap, $user, crCtx($user, ['todo:read']), ['what' => $what]);

    expect($r['status'])->toBe($status)->and($r['body']['error']['code'])->toBe($code)
        ->and(json_encode($r))->not->toContain('LEAK-MARKER');
})->with([
    ['404', 404, 'not_found'],
    ['409', 409, 'conflict'],
    ['423', 423, 'locked'],
    ['403', 403, 'forbidden'],
    ['model', 404, 'not_found'],
    ['boom', 500, 'server_error'],
]);

test('sensitive_off blocks finance and health only', function () {
    $user = User::factory()->withPreset(Preset::Parent)->withGrant(Module::Health, AccessLevel::Edit)->create();
    app(ApiAccess::class)->set(User::factory()->admin()->create(), ApiAccessMode::SensitiveOff);
    $ctx = crCtx($user, ['finance:read', 'health:read', 'todo:read']);

    foreach ([Module::Finance, Module::Health] as $m) {
        $r = crRun(crCap(['module' => $m, 'scopes' => [$m->value.':read']]), $user, $ctx);
        expect($r['status'])->toBe(403)->and($r['body']['error']['code'])->toBe('api_sensitive_disabled');
    }
    expect(crRun(crCap(), $user, $ctx)['status'])->toBe(200)
        ->and(FakeHandler::$runs)->toBe(1)
        ->and(crOutcomes())->toBe(['denied_sensitive', 'denied_sensitive', 'allowed'])
        ->and(AuditEntry::where('event', 'api_call')->where('module', 'finance')->exists())->toBeTrue();
});

test('a meta capability skips the level check but still checks scopes and audits', function () {
    $user = User::factory()->admin()->create();
    $cap = crCap(['name' => 'api_me', 'module' => null, 'scopes' => []]);

    $r = crRun($cap, $user, crCtx($user, []));
    expect($r['status'])->toBe(200)->and(crOutcomes())->toBe(['allowed']);
});

test('error messages follow the token holders language', function () {
    $user = User::factory()->withPreset(Preset::Parent)->create(['locale' => 'sk']);
    $r = crRun(crCap(), $user, crCtx($user, []));

    expect($r['body']['error']['message'])->toBe(__('api.error.insufficient_scope', [], 'sk'))
        ->and($r['body']['error']['message'])->not->toBe(__('api.error.insufficient_scope', [], 'en'));
});

test('the audit via is rest by default and mcp with withVia', function () {
    $user = crParent();
    $ctx = crCtx($user, ['todo:read']);

    crRun(crCap(), $user, $ctx);
    crRun(crCap(), $user, $ctx->withVia('mcp'));

    $vias = AuditEntry::where('event', 'api_call')->orderBy('id')->get()->map(fn ($r) => $r->meta['via'])->all();
    expect($vias)->toBe(['rest', 'mcp'])
        ->and($ctx->via)->toBe('rest')->and($ctx->withVia('mcp')->grant)->toBe($ctx->grant)
        ->and($ctx->withVia('mcp')->scopes)->toBe($ctx->scopes);
});

test('consent audit rows carry the context via', function () {
    $user = crParent();
    $ctx = crCtx($user, ['health:write'])->withVia('mcp');
    ApiContext::bind($ctx);

    app(ConsentAudit::class)->within($user, 'health_ai_notice', null, 'ack', fn () => true);

    expect(AuditEntry::where('event', 'api_consent_recorded')->sole()->meta['via'])->toBe('mcp');
});
