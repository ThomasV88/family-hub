<?php

use App\Access\AccessGate;
use App\Access\AccessLevel;
use App\Access\Preset;
use App\Models\ApiGrant;
use App\Models\AuditEntry;
use App\Models\User;
use App\Notifications\ApiConnectedNotification;
use App\Oauth\ClientRegistry;
use App\Oauth\ConsentScopes;
use App\Oauth\OauthGrantService;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

function cstMember(array $levels = [], bool $api = true): User
{
    $user = User::factory()->withPreset(Preset::Parent)->create();
    foreach ($levels as $module => $level) {
        $user->modulePermissions()->updateOrCreate(['module' => $module], ['level' => $level]);
    }
    $user->forceFill(['api_access' => $api])->save();
    app(AccessGate::class)->forget($user);

    return $user->fresh();
}

function cstModule(array $catalogue, string $key): array
{
    return collect($catalogue['modules'])->firstWhere('key', $key);
}

test('the catalogue ticks todo shopping recipes wishlist read and write and nothing sensitive', function () {
    $c = ConsentScopes::catalogue(cstMember());

    expect(array_column($c['modules'], 'key'))->toBe(['todo', 'shopping', 'recipes', 'wishlist', 'finance', 'health']);
    foreach (['todo', 'shopping', 'recipes', 'wishlist'] as $key) {
        $m = cstModule($c, $key);
        expect($m['read'])->toMatchArray(['default' => true, 'available' => true])
            ->and($m['write'])->toMatchArray(['default' => true, 'available' => true])
            ->and($m['sensitive'])->toBeFalse();
    }
    $finance = cstModule($c, 'finance');
    expect($finance['sensitive'])->toBeTrue()
        ->and($finance['read'])->toMatchArray(['scope' => 'finance:read', 'default' => false, 'available' => true])
        ->and($finance['write']['default'])->toBeFalse()
        ->and($c['extras']['delete'])->toBe(['scope' => 'delete', 'default' => false]);
});

test('toggles the live level cannot use are unavailable and never ticked', function () {
    $c = ConsentScopes::catalogue(cstMember(['finance' => AccessLevel::View, 'recipes' => AccessLevel::None, 'todo' => AccessLevel::View]));

    expect(cstModule($c, 'finance')['read']['available'])->toBeTrue()
        ->and(cstModule($c, 'finance')['write']['available'])->toBeFalse()
        ->and(cstModule($c, 'health')['read']['available'])->toBeFalse()
        ->and(cstModule($c, 'health')['write']['available'])->toBeFalse()
        ->and($c['extras']['healthDocuments'])->toBe(['scope' => 'health:documents', 'default' => false, 'available' => false])
        ->and(cstModule($c, 'recipes')['read'])->toMatchArray(['default' => false, 'available' => false])
        ->and(cstModule($c, 'recipes')['write'])->toMatchArray(['default' => false, 'available' => false])
        ->and(cstModule($c, 'todo')['read']['default'])->toBeTrue()
        ->and(cstModule($c, 'todo')['write'])->toMatchArray(['default' => false, 'available' => false]);
});

test('health documents become available with health view', function () {
    $c = ConsentScopes::catalogue(cstMember(['health' => AccessLevel::View]));

    expect($c['extras']['healthDocuments']['available'])->toBeTrue()->and($c['extras']['healthDocuments']['default'])->toBeFalse();
});

test('validated keeps known usable scopes, drops unknown and unavailable ones', function () {
    $m = cstMember();

    expect(ConsentScopes::validated($m, ['todo:read', 'todo:write', 'health:read', 'bogus:scope', 'mcp:use', 'todo:read']))->toBe(['todo:read', 'todo:write']);
});

test('validated refuses delete without a write scope and an empty selection', function () {
    $m = cstMember();

    expect(fn () => ConsentScopes::validated($m, ['todo:read', 'delete']))->toThrow(ValidationException::class)
        ->and(fn () => ConsentScopes::validated($m, []))->toThrow(ValidationException::class)
        ->and(fn () => ConsentScopes::validated($m, ['health:read']))->toThrow(ValidationException::class)
        ->and(ConsentScopes::validated($m, ['todo:write', 'delete']))->toBe(['todo:write', 'delete']);

    try {
        ConsentScopes::validated($m, ['delete']);
    } catch (ValidationException $e) {
        expect(array_keys($e->errors()))->toBe(['scopes']);
    }
});

test('needsReauth is true for finance, health, documents and delete only', function () {
    expect(ConsentScopes::needsReauth(['todo:read', 'todo:write']))->toBeFalse()
        ->and(ConsentScopes::needsReauth(['todo:read', 'finance:read']))->toBeTrue()
        ->and(ConsentScopes::needsReauth(['health:documents']))->toBeTrue()
        ->and(ConsentScopes::needsReauth(['todo:write', 'delete']))->toBeTrue();
});

test('grant creates one active oauth row and a second grant updates it', function () {
    Notification::fake();
    $m = cstMember();
    $client = app(ClientRegistry::class)->register('chatgpt', ['https://chatgpt.com/connector_platform_oauth_redirect'], 'dcr');

    $first = app(OauthGrantService::class)->grant($m, $client, ['mcp:use', 'todo:read']);
    $second = app(OauthGrantService::class)->grant($m, $client, ['mcp:use', 'todo:read', 'finance:read']);

    expect($second->is($first))->toBeTrue()
        ->and(ApiGrant::where('kind', 'oauth')->whereNull('revoked_at')->count())->toBe(1);
    $row = $first->fresh();
    expect($row->scopes)->toBe(['mcp:use', 'todo:read', 'finance:read'])
        ->and($row->name)->toBe('ChatGPT')
        ->and($row->lifetime->value)->toBe('unlimited')
        ->and($row->expires_at)->toBeNull()
        ->and($row->token_id)->toBeNull()
        ->and(app(ClientRegistry::class)->profileFor((string) $client->getKey())->last_consent_at)->not->toBeNull();
});

test('different clients get separate rows', function () {
    Notification::fake();
    $m = cstMember();
    $a = app(ClientRegistry::class)->register('chatgpt', ['https://chatgpt.com/connector_platform_oauth_redirect'], 'dcr');
    $b = app(ClientRegistry::class)->register('claude', ['https://claude.ai/api/mcp/auth_callback'], 'dcr');

    app(OauthGrantService::class)->grant($m, $a, ['mcp:use', 'todo:read']);
    app(OauthGrantService::class)->grant($m, $b, ['mcp:use', 'todo:read']);

    expect(ApiGrant::where('kind', 'oauth')->whereNull('revoked_at')->count())->toBe(2);
});

test('a revoked row is not reused, the next grant creates a new active row', function () {
    Notification::fake();
    $m = cstMember();
    $client = app(ClientRegistry::class)->register('chatgpt', ['https://chatgpt.com/connector_platform_oauth_redirect'], 'dcr');
    $old = app(OauthGrantService::class)->grant($m, $client, ['mcp:use', 'todo:read']);
    $old->forceFill(['revoked_at' => now()])->save();

    $new = app(OauthGrantService::class)->grant($m, $client, ['mcp:use', 'todo:read']);

    expect($new->is($old))->toBeFalse()->and(ApiGrant::where('kind', 'oauth')->count())->toBe(2);
});

test('grant audits the connection without secrets', function () {
    Notification::fake();
    $m = cstMember();
    $client = app(ClientRegistry::class)->register('claude', ['https://claude.ai/api/mcp/auth_callback'], 'dcr');
    $grant = app(OauthGrantService::class)->grant($m, $client, ['mcp:use', 'finance:read']);

    $row = AuditEntry::where('event', 'oauth_connected')->sole();
    expect($row->meta)->toEqual(['grant' => $grant->id, 'client' => (string) $client->getKey(), 'platform' => 'claude', 'scopes' => 2, 'sensitive' => '1'])
        ->and($row->actor_id)->toBe($m->id);
});

test('the member gets one e-mail per grant in their locale with the client and host only', function () {
    Notification::fake();
    $m = cstMember();
    $m->forceFill(['locale' => 'sk'])->save();
    $client = app(ClientRegistry::class)->register('chatgpt', ['https://chatgpt.com/connector/oauth/abc123'], 'dcr');
    app(OauthGrantService::class)->grant($m, $client, ['mcp:use', 'todo:read', 'todo:write', 'wishlist:read', 'delete']);
    app(OauthGrantService::class)->grant($m, $client, ['mcp:use', 'todo:read']);

    Notification::assertSentToTimes($m, ApiConnectedNotification::class, 2);
    Notification::assertSentTo($m, ApiConnectedNotification::class, function (ApiConnectedNotification $n) use ($m) {
        $text = collect($n->toMail($m)->introLines)->implode(' | ').' '.$n->toMail($m)->subject;

        return $n->scopes === ['mcp:use', 'todo:read', 'todo:write', 'wishlist:read', 'delete']
            && str_contains($text, 'ChatGPT') && str_contains($text, 'chatgpt.com')
            && str_contains($text, 'Todo (čítanie a zmeny)') && str_contains($text, 'Wishlist (čítanie)') && str_contains($text, 'môže aj mazať')
            && str_contains($text, config('app.url').'/settings/connected-apps')
            && ! str_contains($text, 'abc123') && ! str_contains($text, '/connector/')
            && str_contains($n->toMail($m)->subject, 'asistent');
    });
});
