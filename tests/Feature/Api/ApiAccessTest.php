<?php

use App\Access\AccessLevel;
use App\Access\Module;
use App\Access\Preset;
use App\Api\ApiAccess;
use App\Api\ApiAccessMode;
use App\Api\ApiDenied;
use App\Api\AuditIds;
use App\Api\Capability;
use App\Audit\AuditEvent;
use App\Audit\AuditLogger;
use App\Models\AuditEntry;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Str;
use Tests\Support\FailingAuditLogger;

test('api audit events have meta keys, groups and labels in all languages', function () {
    expect(AuditEvent::ApiCall->metaKeys())->toBe(['via', 'token', 'creator', 'client', 'capability', 'outcome', 'record', 'subject', 'document'])
        ->and(AuditEvent::ApiAccessChanged->metaKeys())->toBe(['from', 'to'])
        ->and(AuditEvent::ApiCall->group('health'))->toBe('health')
        ->and(AuditEvent::ApiCall->group('finance'))->toBe('finance')
        ->and(AuditEvent::ApiCall->group('todo'))->toBe('security')
        ->and(AuditEvent::ApiCall->group())->toBe('security')
        ->and(AuditEvent::ApiAccessChanged->group())->toBe('security');

    foreach (['en', 'sk', 'pl'] as $lang) {
        $labels = json_decode(file_get_contents(lang_path($lang.'.json')), true)['audit']['detail'] ?? null;
        foreach ([AuditEvent::ApiCall, AuditEvent::ApiAccessChanged] as $case) {
            expect($labels[$case->value] ?? null)->not->toBeNull("{$lang} label for {$case->value}");
        }
    }
});

test('ApiDenied renders the envelope in the requested language', function () {
    $e = new ApiDenied('forbidden');
    $en = $e->body('en')['error'];
    $sk = $e->body('sk')['error'];
    $pl = $e->body('pl')['error'];
    expect($en['code'])->toBe('forbidden')->and($sk['code'])->toBe('forbidden')
        ->and($en['message'])->not->toBe($sk['message'])->and($sk['message'])->not->toBe($pl['message'])
        ->and($e->status())->toBe(403)
        ->and(ApiDenied::insufficientScope(['todo:write', 'delete'])->headers['WWW-Authenticate'])->toBe('Bearer error="insufficient_scope", scope="todo:write delete"');

    foreach (array_keys(ApiDenied::STATUS) as $code) {
        foreach (['en', 'sk', 'pl'] as $lang) {
            expect(__('api.error.'.$code, [], $lang))->not->toBe('api.error.'.$code);
        }
    }
});

test('AuditIds keeps digits and uuids and drops everything else', function () {
    $cap = new Capability(name: 'x', module: Module::Todo, method: 'GET', uri: 'x', scopes: ['todo:read'], level: AccessLevel::View, handler: stdClass::class, description: 'x', auditIds: ['id' => 'record', 'person' => 'subject', 'doc' => 'document', 'other' => 'bogus']);
    $uuid = (string) Str::uuid();

    expect(AuditIds::from($cap, ['id' => '12', 'person' => $uuid, 'doc' => 'abc', 'other' => '5']))->toBe(['record' => '12', 'subject' => $uuid])
        ->and(AuditIds::from($cap, ['id' => '1 OR 1=1']))->toBe([])
        ->and(AuditIds::from($cap, ['id' => str_repeat('1', 200)]))->toBe([])
        ->and(AuditIds::from($cap, ['id' => 12]))->toBe(['record' => 12])
        ->and(AuditIds::from($cap, ['id' => ['1']]))->toBe([]);
});

test('mode defaults to on and the allowsModule table holds', function () {
    expect(app(ApiAccess::class)->mode())->toBe(ApiAccessMode::On)
        ->and(ApiAccessMode::On->allowsModule(Module::Health))->toBeTrue()
        ->and(ApiAccessMode::SensitiveOff->allowsModule(Module::Health))->toBeFalse()
        ->and(ApiAccessMode::SensitiveOff->allowsModule(Module::Finance))->toBeFalse()
        ->and(ApiAccessMode::SensitiveOff->allowsModule(Module::Todo))->toBeTrue()
        ->and(ApiAccessMode::SensitiveOff->allowsModule(null))->toBeTrue()
        ->and(ApiAccessMode::Off->allowsModule(Module::Todo))->toBeFalse()
        ->and(ApiAccessMode::Off->allowsModule(null))->toBeFalse();
});

test('an admin changes the mode, it persists across requests and is audited', function () {
    $admin = User::factory()->admin()->create();
    app(ApiAccess::class)->set($admin, ApiAccessMode::SensitiveOff);

    app()->forgetScopedInstances();
    expect(app(ApiAccess::class)->mode())->toBe(ApiAccessMode::SensitiveOff);

    $row = AuditEntry::where('event', 'api_access_changed')->sole();
    expect($row->meta)->toEqual(['from' => 'on', 'to' => 'sensitive_off'])->and($row->actor_id)->toBe($admin->id);

    app(ApiAccess::class)->set($admin, ApiAccessMode::SensitiveOff);
    expect(AuditEntry::where('event', 'api_access_changed')->count())->toBe(1);
});

test('only an admin who can sign in may change the mode', function (string $who) {
    $user = match ($who) {
        'parent' => User::factory()->withPreset(Preset::Parent)->create(),
        'child' => User::factory()->child()->create(),
        'disabled admin' => User::factory()->admin()->create(['sign_in_disabled' => true]),
    };

    expect(fn () => app(ApiAccess::class)->set($user, ApiAccessMode::Off))->toThrow(AuthorizationException::class);
    expect(app(ApiAccess::class)->mode())->toBe(ApiAccessMode::On)->and(AuditEntry::count())->toBe(0);
})->with(['parent', 'child', 'disabled admin']);

test('a failed audit write leaves the mode unchanged', function () {
    $admin = User::factory()->admin()->create();
    $this->app->instance(AuditLogger::class, new FailingAuditLogger);

    expect(fn () => app(ApiAccess::class)->set($admin, ApiAccessMode::Off))->toThrow(RuntimeException::class);
    app()->forgetScopedInstances();
    expect(app(ApiAccess::class)->mode())->toBe(ApiAccessMode::On);
});
