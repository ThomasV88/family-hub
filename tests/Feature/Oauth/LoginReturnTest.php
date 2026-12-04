<?php

use App\Models\User;
use App\Oauth\ClientRegistry;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Testing\AssertableInertia as Assert;
use ParagonIE\ConstantTime\Base64UrlSafe;
use Tests\Support\FakeGoogle;
use Tests\Support\FakePasskeys;
use Tests\Support\OauthAuthorize;
use Tests\Support\Totp;

beforeEach(function () {
    Notification::fake();
    RateLimiter::clear('x');
});

/** A signed-in-capable member allowed to connect, and an authorize URL as a guest would open it. */
function lrMember(): User
{
    $user = User::factory()->create(['email' => 'anna@example.test', 'google_id' => 'sub-anna']);
    $user->forceFill(['api_access' => true])->save();

    return $user;
}

function lrUrl(): string
{
    $client = app(ClientRegistry::class)->register('chatgpt', [OauthAuthorize::REDIRECT], 'dcr');

    return OauthAuthorize::authorizeUrl($client);
}

function lrAssertBackAtAuthorize($test, $response, string $url): void
{
    $location = (string) $response->headers->get('Location');
    expect(preg_replace('#^https?://[^/]+#', '', $location))->toBe($url);
    $test->get($url)->assertOk()->assertInertia(fn (Assert $p) => $p->component('Oauth/Authorize', false)->has('authToken'));
}

it('returns to the authorize url after a password sign-in', function () {
    lrMember();
    $url = lrUrl();

    $this->get($url)->assertRedirect('/login');
    $response = $this->post('/login', ['email' => 'anna@example.test', 'password' => 'password']);

    lrAssertBackAtAuthorize($this, $response, $url);
});

it('returns to the authorize url after a Google sign-in', function () {
    lrMember();
    FakeGoogle::configure();
    FakeGoogle::returns('sub-anna', 'anna@example.test');
    $url = lrUrl();

    $this->get($url)->assertRedirect('/login');
    $response = $this->get('/auth/google/callback');

    lrAssertBackAtAuthorize($this, $response, $url);
});

it('returns to the authorize url after password and TOTP', function () {
    $user = lrMember();
    $secret = Totp::enable($user);
    $url = lrUrl();

    $this->get($url)->assertRedirect('/login');
    $this->post('/login', ['email' => 'anna@example.test', 'password' => 'password'])->assertRedirect('/two-factor-challenge');
    $response = $this->post('/two-factor-challenge', ['code' => Totp::code($secret, 1)]);

    lrAssertBackAtAuthorize($this, $response, $url);
});

it('returns to the authorize url after a passkey sign-in', function () {
    $user = lrMember();
    $id = Base64UrlSafe::encodeUnpadded('anna-key');
    DB::table('passkeys')->insert([
        'user_id' => $user->id, 'name' => 'Laptop', 'credential_id' => $id,
        'credential' => json_encode(['x' => 1]), 'created_at' => now(), 'updated_at' => now(),
    ]);
    FakePasskeys::verifies();
    $url = lrUrl();

    $this->get($url)->assertRedirect('/login');
    $this->post('/login', ['email' => 'anna@example.test', 'password' => 'password'])->assertRedirect('/two-factor-challenge');
    $this->getJson('/two-factor-challenge/passkey/options')->assertOk();
    $response = $this->postJson('/two-factor-challenge/passkey', ['credential' => FakePasskeys::assertion($id)])->assertOk();

    expect($response->json('redirect'))->toBe($url);
    $this->get($url)->assertOk()->assertInertia(fn (Assert $p) => $p->component('Oauth/Authorize', false));
});

it('tells the login page about an oauth return as a boolean only', function () {
    $url = lrUrl();

    $this->get('/login')->assertInertia(fn (Assert $p) => $p->component('Auth/Login')->where('oauthReturn', false));

    $this->get($url);
    $page = $this->get('/login');
    $page->assertInertia(fn (Assert $p) => $p->where('oauthReturn', true));
    expect($page->getContent())->not->toContain('code_challenge')->and($page->getContent())->not->toContain('st4te');
});

it('does not flag an ordinary return address', function () {
    $this->get('/finance');

    $this->get('/login')->assertInertia(fn (Assert $p) => $p->where('oauthReturn', false));
});
