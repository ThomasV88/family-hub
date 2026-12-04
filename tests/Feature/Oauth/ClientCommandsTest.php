<?php

use App\Models\OauthClientProfile;
use App\Models\User;
use App\Oauth\ClientRegistry;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Passport\Client;

uses(RefreshDatabase::class);

it('creates a manual client and profile', function () {
    $this->artisan('oauth:client:create', ['platform' => 'chatgpt', 'redirect_uri' => ['https://chatgpt.com/connector/oauth/x']])->assertSuccessful();

    $profile = OauthClientProfile::query()->firstOrFail();
    $client = Client::query()->findOrFail($profile->client_id);
    expect($profile->source)->toBe('manual')->and($profile->platform)->toBe('chatgpt')->and($profile->display_name)->toBe('ChatGPT')
        ->and($profile->redirect_host)->toBe('chatgpt.com')
        ->and($client->secret)->toBeNull()->and($client->confidential())->toBeFalse()
        ->and(Str::isUuid($client->getKey()))->toBeTrue();
});

it('prints only the client id', function () {
    $this->artisan('oauth:client:create', ['platform' => 'claude', 'redirect_uri' => ['https://claude.ai/api/mcp/auth_callback']])
        ->assertSuccessful();
    $id = OauthClientProfile::query()->value('client_id');
    expect($id)->not->toBeNull();
});

it('refuses an off-allowlist uri and a missing or misplaced name', function () {
    $this->artisan('oauth:client:create', ['platform' => 'chatgpt', 'redirect_uri' => ['https://evil.example/cb']])->assertFailed();
    $this->artisan('oauth:client:create', ['platform' => 'other', 'redirect_uri' => ['https://app.example/cb']])->assertFailed();
    $this->artisan('oauth:client:create', ['platform' => 'claude', 'redirect_uri' => ['https://claude.ai/api/mcp/auth_callback'], '--name' => 'Mine'])->assertFailed();
    expect(OauthClientProfile::query()->count())->toBe(0);

    $this->artisan('oauth:client:create', ['platform' => 'other', 'redirect_uri' => ['https://app.example/cb'], '--name' => 'My app'])->assertSuccessful();
    expect(OauthClientProfile::query()->value('display_name'))->toBe('My app');
});

function dcrClient(int $minutesOld, string $source = 'dcr'): string
{
    $client = app(ClientRegistry::class)->register('claude', ['https://claude.ai/api/mcp/auth_callback'], $source);
    OauthClientProfile::query()->whereKey($client->getKey())->update(['registered_at' => now()->subMinutes($minutesOld)]);

    return (string) $client->getKey();
}

it('prunes only old dcr clients without grants or tokens', function () {
    $old = dcrClient(61);
    $mid = dcrClient(30);
    $young = dcrClient(3);
    $manual = dcrClient(500, 'manual');
    $granted = dcrClient(500);
    $tokened = dcrClient(500);
    $user = User::factory()->create();
    DB::table('api_grants')->insert([
        'user_id' => $user->id, 'token_id' => null, 'kind' => 'oauth', 'client_id' => $granted, 'name' => 'x', 'scopes' => '[]',
        'lifetime' => 'oauth', 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('oauth_access_tokens')->insert([
        'id' => Str::random(80), 'user_id' => $user->id, 'client_id' => $tokened, 'revoked' => false, 'created_at' => now(), 'updated_at' => now(),
    ]);

    $this->artisan('oauth:prune-clients')->expectsOutput('1')->assertSuccessful();

    expect(Client::query()->whereKey($old)->exists())->toBeFalse()
        ->and(OauthClientProfile::query()->whereKey($old)->exists())->toBeFalse();
    foreach ([$mid, $young, $manual, $granted, $tokened] as $id) {
        expect(Client::query()->whereKey($id)->exists())->toBeTrue($id);
    }
});

it('schedules the prune every ten minutes', function () {
    $event = collect(app(Schedule::class)->events())->first(fn ($e) => $e->description === 'oauth-prune-clients');
    expect($event)->not->toBeNull()->and($event->expression)->toBe('*/10 * * * *')->and($event->command)->toContain('oauth:prune-clients');
});
