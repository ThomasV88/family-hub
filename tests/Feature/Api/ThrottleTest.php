<?php

use App\Api\ApiContext;
use App\Api\Tokens\ApiClientProvisioner;
use App\Models\ApiGrant;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Support\ApiActor;

beforeEach(fn () => app(ApiClientProvisioner::class)->ensure());

test('a token is limited per token, not per IP: the 121st call is 429, another token of the same user still works', function () {
    $user = User::factory()->admin()->create();
    $a = ApiActor::headers($user, ['todo:read']);
    $b = ApiActor::headers($user, ['todo:read']);

    for ($i = 0; $i < 120; $i++) {
        expect($this->getJson('/api/v1/me', $a)->status())->toBe(200);
    }
    $limited = $this->getJson('/api/v1/me', $a);

    expect($limited->status())->toBe(429)
        ->and($limited->json('error.code'))->toBe('too_many_requests')
        ->and($limited->headers->has('Retry-After'))->toBeTrue();
    // One kernel serves every request of a test; a real server starts each request with a fresh guard.
    app('auth')->forgetGuards();
    $this->getJson('/api/v1/me', $b)->assertOk();
});

test('the sensitive and ai limiters resolve to their numbers per grant', function () {
    $user = User::factory()->create();
    $grant = ApiGrant::factory()->create(['user_id' => $user->id, 'scopes' => ['todo:read']]);
    ApiContext::bind(new ApiContext($grant, 'tid', ['todo:read']));

    $sensitive = RateLimiter::limiter('api-sensitive')(Request::create('/'));
    $ai = RateLimiter::limiter('api-ai')(Request::create('/'));

    expect($sensitive)->toBeInstanceOf(Limit::class)
        ->and($sensitive->maxAttempts)->toBe(60)->and($sensitive->decaySeconds)->toBe(60)
        ->and($ai)->toHaveCount(2)
        ->and([$ai[0]->maxAttempts, $ai[0]->decaySeconds])->toBe([10, 3600])
        ->and([$ai[1]->maxAttempts, $ai[1]->decaySeconds])->toBe([30, 86400])
        ->and($sensitive->key)->toContain((string) $grant->id)->not->toContain('127.0.0.1');
});

test('repeated failed authentication is throttled per IP before any token work', function () {
    $user = User::factory()->create();
    $valid = ApiActor::headers($user, ['todo:read']);

    for ($i = 0; $i < 30; $i++) {
        expect($this->getJson('/api/v1/me', ['Authorization' => 'Bearer nope.'.$i.'.x'])->status())->toBe(401);
    }

    $queries = [];
    DB::listen(function ($query) use (&$queries) {
        if (str_contains($query->sql, 'oauth_') || str_contains($query->sql, 'api_grants')) {
            $queries[] = $query->sql;
        }
    });
    $blocked = $this->getJson('/api/v1/me', $valid);

    expect($blocked->status())->toBe(429)
        ->and($blocked->json('error.code'))->toBe('too_many_requests')
        ->and($blocked->headers->has('Retry-After'))->toBeTrue()
        ->and($queries)->toBe([]);
});

test('successful calls do not count as failed authentication', function () {
    $headers = ApiActor::headers(User::factory()->admin()->create(), ['todo:read']);

    for ($i = 0; $i < 35; $i++) {
        $this->getJson('/api/v1/me', $headers)->assertOk();
    }
});
