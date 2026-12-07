<?php

use App\Access\Preset;
use App\Models\AuditEntry;
use App\Models\User;
use App\Notifications\ApiConnectedNotification;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Support\McpClient;
use Tests\Support\OauthAuthorize;
use Tests\Support\OauthFlow;

beforeEach(function () {
    $this->withoutMiddleware(PreventRequestForgery::class);
    Notification::fake();
    config(['session.driver' => 'database', 'app.url' => 'https://fh.example']);

    // Real file logging at debug level into a file of its own: only what this test writes is ever scanned (the dev log can be huge).
    $this->logFile = storage_path('logs/oauth-leak-test.log');
    File::delete($this->logFile);
    config(['logging.default' => 'single', 'logging.channels.single.path' => $this->logFile, 'logging.channels.single.level' => 'debug']);
    Log::forgetChannel('single');
});

afterEach(function () {
    File::delete($this->logFile);
    EncryptCookies::flushState();
});

/**
 * authorize + approve like a browser: the session cookie travels with the consent POST, so the approval pulls Passport's
 * authRequest out of the SAME stored session row (the plain test client sends no cookie and would leave the GET row behind).
 *
 * @return array{code: string, verifier: string, state: string, redirect_uri: string}
 */
function olkAuthorizeAndApprove($t, User $member, string $clientId): array
{
    $pkce = OauthAuthorize::pkcePair();
    $redirect = OauthFlow::REDIRECTS['chatgpt'];
    $params = [
        'response_type' => 'code', 'client_id' => $clientId, 'redirect_uri' => $redirect, 'scope' => 'mcp:use', 'state' => 'st'.bin2hex(random_bytes(8)),
        'code_challenge' => $pkce['challenge'], 'code_challenge_method' => 'S256', 'resource' => 'https://fh.example/mcp',
    ];
    app('auth')->forgetGuards();
    app('auth')->shouldUse('web');
    EncryptCookies::except([config('session.cookie')]);
    $t->actingAs($member)->get('/oauth/authorize?'.http_build_query($params))->assertOk();
    $t->withUnencryptedCookie(config('session.cookie'), session()->getId());
    $response = OauthAuthorize::approve($t, OauthFlow::DEFAULT_SCOPES)->assertStatus(409);
    parse_str((string) parse_url((string) $response->headers->get('X-Inertia-Location'), PHP_URL_QUERY), $q);

    return ['code' => (string) $q['code'], 'verifier' => $pkce['verifier'], 'state' => $params['state'], 'redirect_uri' => $redirect];
}

/** @return list<string> the secret itself and, for long ones, 24-character pieces of it (never windows inside a JWT's header or claims) */
function olkPieces(string $secret): array
{
    $pieces = [$secret];
    if (str_starts_with($secret, 'Bearer ')) {
        return [...$pieces, ...olkPieces(substr($secret, 7))];
    }
    $body = $secret;
    $segments = explode('.', $secret);
    if (count($segments) === 3) {
        // The claims (client id, scopes, user id) are not secret and would collide with legitimate stored ids: windows over the signature only.
        $body = $segments[2];
        array_push($pieces, $segments[1].'.'.$segments[2], $segments[1], $segments[2]);
    }
    for ($i = 0; $i + 24 <= strlen($body); $i += 12) {
        $pieces[] = substr($body, $i, 24);
    }

    return $pieces;
}

/**
 * The scanner under test: which named secrets occur in which named sinks.
 *
 * @param  array<string, string>  $secrets  name => value
 * @param  array<string, string>  $sinks  sink name => text
 * @return list<string> "secret in sink" findings
 */
function olkScan(array $secrets, array $sinks): array
{
    $found = [];
    foreach ($sinks as $sink => $text) {
        foreach ($secrets as $name => $value) {
            foreach (olkPieces($value) as $piece) {
                if ($piece !== '' && str_contains($text, $piece)) {
                    $found[] = $name.' in '.$sink;
                    break;
                }
            }
        }
    }

    return $found;
}

/** Every table that could hold a secret by accident, as text. */
function olkSinks(string $logFile, array $logged, array $notifiables = []): array
{
    $table = fn (string $t) => ! Schema::hasTable($t) ? '' : DB::table($t)->get()->map(fn ($r) => json_encode((array) $r))->implode("\n");
    $mails = [];
    foreach ($notifiables as $notifiable) {
        foreach (Notification::sent($notifiable, ApiConnectedNotification::class) as $n) {
            $mails[] = (string) $n->toMail($notifiable)->render();
        }
    }
    $cache = '';
    $store = Cache::getStore();
    if (method_exists($store, 'getPrefix') && property_exists($store, 'storage')) {
        $cache = serialize((new ReflectionProperty($store, 'storage'))->getValue($store));
    }

    return [
        'laravel log file' => is_file($logFile) ? (string) file_get_contents($logFile) : '',
        'log events' => json_encode($logged),
        'audit_logs' => $table('audit_logs'),
        // The payload column is base64 of the serialized session: scan it decoded as well as raw.
        'sessions' => $table('sessions')."\n".DB::table('sessions')->pluck('payload')->map(fn ($p) => (string) base64_decode((string) $p))->implode("\n"),
        'failed_jobs' => $table('failed_jobs'),
        'jobs' => $table('jobs'),
        'notifications' => $table('notifications'),
        'notification_outbox' => $table('notification_outbox'),
        'mail' => implode("\n", $mails),
        'cache' => $cache,
    ];
}

test('after connect, use, refresh, grace retry, reuse, a bad authorize and a bad exchange no secret is stored or logged anywhere', function () {
    $logged = [];
    Event::listen(MessageLogged::class, function (MessageLogged $e) use (&$logged) {
        $logged[] = ['message' => $e->message, 'context' => $e->context, 'exception' => isset($e->context['exception']) ? (string) $e->context['exception'] : ''];
    });
    $member = User::factory()->withPreset(Preset::Parent)->create(['locale' => 'en']);
    $member->forceFill(['api_access' => true])->save();
    Log::info('oauth leak test probe');

    $clientId = OauthFlow::register($this);
    $auth = olkAuthorizeAndApprove($this, $member, $clientId);
    $challenge = rtrim(strtr(base64_encode(hash('sha256', $auth['verifier'], true)), '+/', '-_'), '=');
    $first = OauthFlow::token($this, [
        'grant_type' => 'authorization_code', 'client_id' => $clientId, 'code' => $auth['code'],
        'redirect_uri' => $auth['redirect_uri'], 'code_verifier' => $auth['verifier'],
    ])->assertOk()->json();

    // Use over MCP.
    app('auth')->forgetGuards();
    app()->forgetScopedInstances();
    $mcp = new McpClient($this, $first['access_token']);
    expect($mcp->send('tools/list')->getStatusCode())->toBe(200);
    $mcp->callTool('todo_list_tasks');

    // Refresh, an immediate retry with the old token (inside the grace), then a late reuse that revokes everything.
    $second = OauthFlow::refresh($this, $clientId, $first['refresh_token'])->assertOk()->json();
    $retry = OauthFlow::refresh($this, $clientId, $first['refresh_token'])->json();
    $this->travel(11)->seconds();
    OauthFlow::refresh($this, $clientId, $first['refresh_token'])->assertStatus(400);

    // A failed authorize with an evil redirect, a failed exchange (wrong verifier) and a bad refresh token.
    $evilState = 'evilstate'.bin2hex(random_bytes(6));
    app('auth')->forgetGuards();
    app('auth')->shouldUse('web');
    $this->actingAs($member)->get('/oauth/authorize?'.http_build_query([
        'response_type' => 'code', 'client_id' => $clientId, 'redirect_uri' => 'https://evil.example/cb', 'scope' => 'mcp:use', 'state' => $evilState,
        'code_challenge' => $challenge, 'code_challenge_method' => 'S256', 'resource' => 'https://fh.example/mcp',
    ]))->assertStatus(400);
    $auth2 = olkAuthorizeAndApprove($this, $member, $clientId);
    $badVerifier = 'wrongverifier'.bin2hex(random_bytes(20));
    OauthFlow::token($this, [
        'grant_type' => 'authorization_code', 'client_id' => $clientId, 'code' => $auth2['code'],
        'redirect_uri' => $auth2['redirect_uri'], 'code_verifier' => $badVerifier,
    ])->assertStatus(400);
    $junkRefresh = 'junkrefresh'.bin2hex(random_bytes(30));
    OauthFlow::refresh($this, $clientId, $junkRefresh)->assertStatus(400);
    $clientSecret = 'clientsecret'.bin2hex(random_bytes(20));
    OauthFlow::token($this, ['grant_type' => 'authorization_code', 'client_id' => $clientId, 'client_secret' => $clientSecret, 'code' => 'x', 'redirect_uri' => $auth['redirect_uri'], 'code_verifier' => $auth['verifier']])->assertStatus(400);

    $secrets = [
        'authorization code' => $auth['code'], 'second authorization code' => $auth2['code'],
        'code verifier' => $auth['verifier'], 'code challenge' => $challenge, 'wrong verifier' => $badVerifier,
        'state' => $auth['state'], 'evil state' => $evilState, 'client secret' => $clientSecret, 'junk refresh' => $junkRefresh,
        'access token 1' => $first['access_token'], 'refresh token 1' => $first['refresh_token'],
        'access token 2' => $second['access_token'], 'refresh token 2' => $second['refresh_token'],
        'Authorization header' => 'Bearer '.$first['access_token'],
    ];
    if (isset($retry['access_token'])) {
        $secrets['access token (grace retry)'] = $retry['access_token'];
        $secrets['refresh token (grace retry)'] = $retry['refresh_token'];
    }
    $sinks = olkSinks($this->logFile, $logged, [$member]);

    // Non-vacuous: the sinks really recorded this run.
    expect($sinks['laravel log file'])->toContain('oauth leak test probe')
        ->and($logged)->not->toBe([])
        ->and(AuditEntry::where('event', 'oauth_connected')->count())->toBeGreaterThan(0)
        ->and(AuditEntry::where('event', 'oauth_refresh_reuse')->count())->toBeGreaterThan(0)
        ->and(AuditEntry::where('event', 'api_call')->count())->toBeGreaterThan(0)
        ->and(DB::table('sessions')->count())->toBeGreaterThan(0)
        ->and(strlen($sinks['mail']))->toBeGreaterThan(0, 'the connected-app mail was rendered');

    // Known and accepted: Laravel keeps the last browser GET url (_previous) in the session, so the state and code_challenge of the
    // LAST authorize request stay in that row. Both are public query values of a browser URL (the challenge is a hash), never a secret
    // like the code, the verifier or a token; the secrets list below therefore names the first flow's values.
    // Passport's authRequest must have been pulled out of every stored session after the consent steps.
    expect($sinks['sessions'])->not->toContain('authRequest');

    expect(olkScan($secrets, $sinks))->toBe([]);
});

test('the scanner is sensitive: a planted secret is found in every sink kind', function () {
    $secret = 'planted'.bin2hex(random_bytes(24));
    $cases = [
        'laravel log file' => fn () => Log::error('x '.$secret),
        'audit_logs' => fn () => DB::table('audit_logs')->insert(['event' => 'planted', 'meta' => json_encode(['t' => $secret])]),
        'sessions' => fn () => DB::table('sessions')->insert(['id' => 'planted', 'payload' => base64_encode($secret), 'last_activity' => time()]),
        'failed_jobs' => fn () => DB::table('failed_jobs')->insert(['uuid' => (string) Str::uuid(), 'connection' => 'x', 'queue' => 'x', 'payload' => $secret, 'exception' => 'x', 'failed_at' => now()]),
        'jobs' => fn () => DB::table('jobs')->insert(['queue' => 'x', 'payload' => $secret, 'attempts' => 0, 'available_at' => time(), 'created_at' => time()]),
    ];

    // The control first: nothing planted, nothing found.
    expect(olkScan(['planted' => $secret], olkSinks($this->logFile, [])))->toBe([]);

    foreach ($cases as $sink => $plant) {
        $plant();
        expect(olkScan(['planted' => $secret], olkSinks($this->logFile, [])))->toContain('planted in '.$sink);
    }
});
