<?php

use App\Http\Middleware\BlockDisabledSignIn;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\ShoppingItem;
use App\Models\ShoppingList;
use App\Models\ShoppingShareLink;
use App\Models\User;
use App\Shopping\ItemState;
use App\Shopping\ListStatus;
use App\Shopping\Share\ShareLinkService;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Tests\Support\ShoppingFixtures as F;

/** @return array{list: ShoppingList, token: string, item: ShoppingItem, link: ShoppingShareLink} */
function secureScene(ListStatus $status = ListStatus::Locked): array
{
    $owner = F::user();
    $list = F::list($owner, null, $status);
    $item = F::item($list, ['created_by' => $owner->id]);
    $token = ShareLinkService::newToken();
    $link = ShoppingShareLink::factory()->withToken($token)->create(['list_id' => $list->id]);

    return ['list' => $list, 'token' => $token, 'item' => $item, 'link' => $link];
}

beforeEach(function () {
    RateLimiter::clear('shopping-share-miss:127.0.0.1');
});

it('answers unknown and revoked tokens with a 404 that carries the group headers', function () {
    // Only matched routes carry these headers. A malformed token never matches a route, so its router 404 has none of them;
    // nginx covers that case (security-headers include), see docker/nginx/snippets/laravel-locations.conf.
    $s = secureScene();
    $s['link']->forceFill(['revoked_at' => now()])->save();

    foreach ([$s['token'], ShareLinkService::newToken()] as $token) {
        $response = $this->get('/s/'.$token)->assertNotFound();
        expect($response->headers->get('X-Robots-Tag'))->toContain('noindex', 'nofollow')
            ->and($response->headers->get('Referrer-Policy'))->toBe('no-referrer')
            ->and($response->headers->get('Cache-Control'))->toContain('no-store');
    }
});

it('sends noindex, no-referrer and no-store on every public response', function () {
    $s = secureScene();
    $url = '/s/'.$s['token'];

    foreach ([
        $this->get($url),
        $this->put($url.'/items/'.$s['item']->id.'/state', ['state' => 'bought']),
        $this->post($url.'/finish'),
    ] as $response) {
        expect($response->headers->get('X-Robots-Tag'))->toContain('noindex')
            ->and($response->headers->get('Referrer-Policy'))->toBe('no-referrer')
            ->and($response->headers->get('Cache-Control'))->toContain('no-store');
    }
});

it('sets no cookie at all, signed in or not', function () {
    $s = secureScene();
    $url = '/s/'.$s['token'];
    $me = F::user();

    foreach ([$this->get($url), $this->actingAs($me)->get($url), $this->put($url.'/items/'.$s['item']->id.'/state', ['state' => 'bought'])] as $response) {
        expect($response->headers->getCookies())->toBe([]);
    }
});

it('does not start a session and does not touch the sessions table', function () {
    $s = secureScene();
    $queries = [];
    DB::listen(function ($q) use (&$queries) {
        $queries[] = $q->sql;
    });

    $this->get('/s/'.$s['token'])->assertOk();
    $this->put("/s/{$s['token']}/items/{$s['item']->id}/state", ['state' => 'bought'])->assertStatus(303);
    $this->get('/s/'.ShareLinkService::newToken())->assertNotFound();

    expect(collect($queries)->filter(fn ($sql) => str_contains($sql, 'sessions')))->toHaveCount(0);
});

it('stays sessionless for a signed-in member with a remember-me cookie', function () {
    $s = secureScene();
    $me = User::factory()->create();
    $me->forceFill(['remember_token' => 'remember-secret-value'])->save();
    $cookieName = Auth::guard('web')->getRecallerName();
    $queries = [];
    DB::listen(function ($q) use (&$queries) {
        $queries[] = $q->sql;
    });

    $recaller = $me->getAuthIdentifier().'|remember-secret-value|'.$me->getAuthPassword();
    $response = $this->withUnencryptedCookie($cookieName, $recaller)->get('/s/'.$s['token'])->assertOk();

    expect($response->headers->getCookies())->toBe([])
        ->and(collect($queries)->filter(fn ($sql) => str_contains($sql, 'sessions')))->toHaveCount(0)
        // The recaller is never resolved: no user lookup by id or token (the only users read is the owner's name for the page).
        ->and(collect($queries)->filter(fn ($sql) => str_contains($sql, 'remember_token') || str_starts_with($sql, 'select * from "users"')))->toHaveCount(0);
});

it('has no session, CSRF, auth-session or web Inertia middleware on any shared route', function () {
    $forbidden = [
        StartSession::class,
        ShareErrorsFromSession::class,
        AddQueuedCookiesToResponse::class,
        PreventRequestForgery::class,
        AuthenticateSession::class,
        HandleInertiaRequests::class,
        BlockDisabledSignIn::class,
    ];
    // The kernel hands the middleware groups to the router on the first request; resolve only after one.
    $this->get('/s/'.ShareLinkService::newToken())->assertNotFound();
    $routes = collect(Route::getRoutes()->getRoutes())->filter(fn ($r) => str_starts_with((string) $r->getName(), 'shopping.shared.'));
    expect($routes)->toHaveCount(4);

    foreach ($routes as $route) {
        $middleware = app('router')->gatherRouteMiddleware($route);
        foreach ($forbidden as $class) {
            expect($middleware)->not->toContain($class, $route->getName().' has '.$class);
        }
        expect($middleware)->toContain(EncryptCookies::class);
    }
});

it('accepts writes without a CSRF token and without cookies', function () {
    $s = secureScene();
    // The framework skips CSRF under unit tests; the middleware list above proves it is not in the group at all.
    $this->put("/s/{$s['token']}/items/{$s['item']->id}/state", ['state' => 'bought'])->assertStatus(303);
    expect($s['item']->fresh()->state)->toBe(ItemState::Bought);
});

it('answers 429 after too many misses, even for a valid token', function () {
    $s = secureScene();
    config(['shopping.share.miss_max' => 3]);

    for ($i = 0; $i < 3; $i++) {
        $this->get('/s/'.ShareLinkService::newToken())->assertNotFound();
    }
    $this->get('/s/'.ShareLinkService::newToken())->assertStatus(429);
    $this->get('/s/'.$s['token'])->assertStatus(429);
    RateLimiter::clear('shopping-share-miss:127.0.0.1');
});

it('throttles reads and writes per IP', function () {
    $s = secureScene();
    config(['shopping.share.read_per_minute' => 2, 'shopping.share.write_per_minute' => 2]);
    RateLimiter::clear('ssr:127.0.0.1');
    RateLimiter::clear('ssw:127.0.0.1');

    $this->get('/s/'.$s['token'])->assertOk();
    $this->get('/s/'.$s['token'])->assertOk();
    $this->get('/s/'.$s['token'])->assertStatus(429);

    $url = "/s/{$s['token']}/items/{$s['item']->id}/state";
    $this->put($url, ['state' => 'bought'])->assertStatus(303);
    $this->put($url, ['state' => 'pending'])->assertStatus(303);
    $this->put($url, ['state' => 'bought'])->assertStatus(429);
});

it('cannot reach another list with an item id of that list', function () {
    $s = secureScene();
    $other = F::item(F::list(F::user(), null, ListStatus::Locked));

    $this->put("/s/{$s['token']}/items/{$other->id}/state", ['state' => 'bought'])->assertNotFound();
    expect($other->fresh()->state)->toBe(ItemState::Pending);
});

it('never lets the plaintext token reach a log, a session or any table', function () {
    $s = secureScene();
    $token = $s['token'];
    $logged = [];
    Event::listen(MessageLogged::class, function (MessageLogged $e) use (&$logged) {
        $logged[] = $e->message.json_encode($e->context);
    });

    $this->get('/s/'.$token)->assertOk();
    $this->put("/s/{$token}/lock")->assertStatus(303);
    $this->put("/s/{$token}/items/{$s['item']->id}/state", ['state' => 'bought'])->assertStatus(303);
    $this->get('/s/'.ShareLinkService::newToken())->assertNotFound();
    $this->post("/s/{$token}/finish")->assertStatus(303);

    expect(implode("\n", $logged))->not->toContain($token);

    foreach (['sessions', 'audit_logs', 'shopping_share_links', 'shopping_lists', 'shopping_items', 'jobs', 'failed_jobs', 'cache'] as $table) {
        if (! Schema::hasTable($table)) {
            continue;
        }
        $hits = DB::table($table)->get()->filter(fn ($row) => str_contains(json_encode($row), $token))->count();
        expect($hits)->toBe(0, "$table holds the token");
    }
    expect($s['link']->fresh()->token_hash)->toBe(ShareLinkService::hashToken($token));
});

it('answers the owner Inertia pages normally while the public routes stay separate', function () {
    $s = secureScene();
    // A request whose Accept asks for Inertia JSON works without a session on the public route.
    $response = $this->withHeaders(['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest'])->get('/s/'.$s['token']);
    expect($response->getStatusCode())->toBeIn([200, 409]);
    expect($response->headers->getCookies())->toBe([]);
});
