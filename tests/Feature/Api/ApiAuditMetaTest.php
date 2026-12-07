<?php

use App\Access\Preset;
use App\Api\Tokens\ApiClientProvisioner;
use App\Api\Tokens\ApiTokenService;
use App\Api\Tokens\Lifetime;
use App\Audit\AuditEvent;
use App\Audit\AuditLogger;
use App\Models\ApiGrant;
use App\Models\AuditEntry;
use App\Models\User;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Notification::fake();
    app(ApiClientProvisioner::class)->ensure();
});

function auditCallRow(): AuditEntry
{
    return AuditEntry::where('event', 'api_call')->latest('id')->firstOrFail();
}

function callTodo(string $plain): void
{
    app('auth')->forgetGuards();
    app()->forgetScopedInstances();
    test()->getJson('/api/v1/todo/tasks', ['Authorization' => 'Bearer '.$plain, 'Accept' => 'application/json'])->assertOk();
}

test('an api_call row carries the holder as actor and the token creator in meta', function () {
    $admin = User::factory()->admin()->create();
    $parent = User::factory()->withPreset(Preset::Parent)->create();
    $token = app(ApiTokenService::class)->issue($parent, 'x', ['todo:read'], Lifetime::D30, $admin);

    callTodo($token->plainText);

    $row = auditCallRow();
    expect($row->actor_id)->toBe($parent->id)
        ->and($row->meta['creator'])->toBe($admin->id)
        ->and($row->meta['token'])->toBe($token->grant->getKey())
        ->and(array_keys($row->meta))->toEqualCanonicalizing(['via', 'token', 'creator', 'client', 'capability', 'outcome']);
});

test('a token issued by the holder has the holder as creator', function () {
    $parent = User::factory()->withPreset(Preset::Parent)->create();
    $token = app(ApiTokenService::class)->issue($parent, 'x', ['todo:read'], Lifetime::D30);

    callTodo($token->plainText);

    expect(auditCallRow()->meta['creator'])->toBe($parent->id);
});

test('a grant without a creator writes no creator key', function () {
    $parent = User::factory()->withPreset(Preset::Parent)->create();
    $token = app(ApiTokenService::class)->issue($parent, 'x', ['todo:read'], Lifetime::D30);
    ApiGrant::whereKey($token->grant->getKey())->update(['created_by_id' => null]);

    callTodo($token->plainText);

    expect(auditCallRow()->meta)->not->toHaveKey('creator');
});

test('the logger accepts the new events and rejects unknown keys', function () {
    $user = User::factory()->admin()->create();
    $logger = app(AuditLogger::class);

    $logger->record(AuditEvent::ApiConsentRecorded, $user, ['via' => 'rest', 'token' => 1, 'creator' => 2, 'kind' => 'health_ai_consent', 'subject' => 3, 'value' => 'on']);
    $logger->record(AuditEvent::ApiTokensRevokedOnDemotion, $user, ['holder' => $user->id, 'count' => 3, 'created' => 1]);

    expect(AuditEntry::whereIn('event', ['api_consent_recorded', 'api_tokens_revoked_on_demotion'])->count())->toBe(2);
    expect(fn () => $logger->record(AuditEvent::ApiConsentRecorded, $user, ['via' => 'rest', 'secret' => 'x']))->toThrow(InvalidArgumentException::class);
});

test('both new events have labels in en, sk and pl', function () {
    foreach (['en', 'sk', 'pl'] as $locale) {
        $detail = json_decode(file_get_contents(base_path("lang/{$locale}.json")), true)['audit']['detail'];
        foreach (['api_call_creator', 'api_consent_recorded_recipes_ai_notice', 'api_consent_recorded_health_ai_consent_on', 'api_consent_recorded_health_ai_consent_off',
            'api_consent_recorded_health_ai_notice', 'api_consent_recorded_health_ocr_notice', 'api_tokens_revoked_on_demotion'] as $key) {
            expect($detail)->toHaveKey($key);
        }
    }
});
