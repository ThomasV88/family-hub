<?php

namespace Tests\Support;

use App\Access\Preset;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use App\Models\Wish;
use App\Models\WishContribution;
use App\Models\WishlistGroup;
use App\Models\WishlistManager;
use App\Models\WishReservation;
use App\Wishlist\Groups\GroupMode;
use Illuminate\Http\Request;
use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Shared machinery of the reservation leak tests: surfaces are enumerated from the router at run time,
 * so routes added by later plans are covered the moment they exist.
 */
class WishlistPrivacy
{
    public const CANARY_NAME = 'ZxCanaryGiver';

    public const CANARY_AMOUNT_MINOR = 777700;

    /**
     * @param  bool  $includeGiving  false drops the viewer-scoped giving GETs (the shopping list queries the viewer's
     *                               own reservations on other people's lists, by design)
     * @return list<LaravelRoute> every GET route of the wishlist plus the pages that could summarise it
     */
    public static function surfaces(bool $includeGiving = true): array
    {
        $extra = ['home', 'settings.index', 'settings.notifications'];
        $out = [];
        foreach (Route::getRoutes() as $route) {
            $name = $route->getName();
            if ($name === null || ! in_array('GET', $route->methods(), true)) {
                continue;
            }
            if (! $includeGiving && str_starts_with($name, 'wishlist.giving.')) {
                continue;
            }
            if (str_starts_with($name, 'wishlist.') || in_array($name, $extra, true)) {
                $out[] = $route;
            }
        }

        return $out;
    }

    /** @return list<LaravelRoute> every non-GET wishlist.giving.* route */
    public static function givingWrites(): array
    {
        $out = [];
        foreach (Route::getRoutes() as $route) {
            $name = $route->getName();
            if ($name !== null && str_starts_with($name, 'wishlist.giving.') && ! in_array('GET', $route->methods(), true)) {
                $out[] = $route;
            }
        }

        return $out;
    }

    /**
     * owner and manager are recipient-side; giver and giver2 are not.
     *
     * @return array{owner: User, manager: User, giver: User, giver2: User, wish: Wish, twin: Wish}
     */
    public static function scenario(): array
    {
        $owner = User::factory()->withPreset(Preset::Parent)->create(['name' => 'Olga Owner']);
        $manager = User::factory()->withPreset(Preset::Parent)->create(['name' => 'Milan Manager']);
        WishlistManager::factory()->create(['owner_id' => $owner->id, 'manager_id' => $manager->id]);
        $giver = User::factory()->withPreset(Preset::Child)->create(['name' => self::CANARY_NAME]);
        $giver2 = User::factory()->withPreset(Preset::Grandparent)->create(['name' => 'Gita Giver']);

        return [
            'owner' => $owner,
            'manager' => $manager,
            'giver' => $giver,
            'giver2' => $giver2,
            'wish' => Wish::factory()->create(['owner_id' => $owner->id, 'title' => 'Plain wish']),
            'twin' => Wish::factory()->create(['owner_id' => $owner->id, 'title' => 'Twin wish']),
        ];
    }

    /**
     * Group lists: memberA and memberB belong to the group, the canary giver is an outsider (eligible giver of a
     * gifts group, excluded from a shared one). 'owner' aliases memberA so the generic providers keep working.
     *
     * @return array{owner: User, memberA: User, memberB: User, giver: User, giver2: User, group: WishlistGroup, wish: Wish, twin: Wish}
     */
    public static function groupScenario(GroupMode $mode): array
    {
        $memberA = User::factory()->withPreset(Preset::Parent)->create(['name' => 'Ada Member']);
        $memberB = User::factory()->withPreset(Preset::Parent)->create(['name' => 'Bert Member']);
        $giver = User::factory()->withPreset(Preset::Child)->create(['name' => self::CANARY_NAME]);
        $giver2 = User::factory()->withPreset(Preset::Grandparent)->create(['name' => 'Gita Giver']);
        $factory = WishlistGroup::factory()->withMembers([$memberA, $memberB]);
        $group = ($mode === GroupMode::Shared ? $factory->shared() : $factory)->create(['name' => 'Canary group']);

        return [
            'owner' => $memberA,
            'memberA' => $memberA,
            'memberB' => $memberB,
            'giver' => $giver,
            'giver2' => $giver2,
            'group' => $group,
            'wish' => Wish::factory()->forGroup($group)->create(['title' => 'Group wish']),
            'twin' => Wish::factory()->forGroup($group)->create(['title' => 'Group twin']),
        ];
    }

    /** A reservation by the canary giver, co-buy open, plus a second giver's 7777.00 share. */
    public static function seedReservationWithCoBuy(Wish $wish, User $giver, User $giver2): WishReservation
    {
        $reservation = WishReservation::factory()->cobuyOpen()->create(['wish_id' => $wish->id, 'user_id' => $giver->id]);
        WishContribution::factory()->create([
            'reservation_id' => $reservation->id,
            'user_id' => $giver2->id,
            'amount_minor' => self::CANARY_AMOUNT_MINOR,
        ]);

        return $reservation;
    }

    /**
     * @param  array<string, mixed>  $ctx  scenario
     * @return array<string, string|int>
     */
    public static function params(LaravelRoute $route, array $ctx): array
    {
        $providers = [
            'wish' => fn () => $ctx['wish']->id,
            'variant' => fn () => 'thumb',
            'token' => fn () => str_repeat('a', 40),
            'member' => fn () => $ctx['owner']->id,
            'occasion' => fn () => self::occasionId($ctx['owner']),
            'group' => fn () => $ctx['group']->id ?? WishlistGroup::factory()->create(['created_by_id' => $ctx['owner']->id])->id,
        ];
        $params = [];
        foreach ($route->parameterNames() as $name) {
            if (! isset($providers[$name])) {
                throw new RuntimeException('No privacy-test provider for parameter {'.$name.'} of route '.$route->getName());
            }
            $params[$name] = $providers[$name]();
        }

        return $params;
    }

    private static function occasionId(User $owner): int
    {
        $model = 'App\\Models\\WishOccasion';
        if (! class_exists($model)) {
            throw new RuntimeException('Route with {occasion} exists but '.$model.' does not');
        }

        return $model::factory()->create(['user_id' => $owner->id])->id;
    }

    /**
     * URLs requested for one route: the route itself and, for the list page, its query variants.
     *
     * @param  array<string, mixed>  $ctx
     * @return list<string>
     */
    public static function urls(LaravelRoute $route, array $ctx): array
    {
        $url = route($route->getName(), self::params($route, $ctx), false);
        if ($route->getName() !== 'wishlist.index') {
            return [$url];
        }
        $member = $ctx['owner']->id;

        $urls = [
            $url,
            $url.'?member='.$member,
            $url.'?member='.$member.'&wish='.$ctx['wish']->id,
            $url.'?member='.$member.'&available=1',
        ];
        if (isset($ctx['group'])) {
            $group = $ctx['group']->id;
            $urls[] = $url.'?group='.$group;
            $urls[] = $url.'?group='.$group.'&wish='.$ctx['wish']->id;
            $urls[] = $url.'?group='.$group.'&available=1';
        }

        return $urls;
    }

    /**
     * Requests every surface twice (Inertia and HTML) as $viewer and returns the normalised responses.
     *
     * @param  array<string, mixed>  $ctx
     * @return array<string, string>
     */
    public static function capture(object $test, User $viewer, array $ctx, bool $includeGiving = true): array
    {
        $version = self::inertiaVersion();
        $out = [];
        foreach (self::surfaces($includeGiving) as $route) {
            foreach (self::urls($route, $ctx) as $url) {
                foreach (['inertia', 'html'] as $kind) {
                    app('auth')->forgetGuards();
                    app('cache')->store()->flush();
                    $test->flushSession();
                    $headers = $kind === 'inertia' ? ['X-Inertia' => 'true', 'X-Inertia-Version' => $version] : [];
                    $response = $test->actingAs($viewer)->get($url, $headers);
                    $out[$kind.' '.$url] = self::normalise($response);
                }
            }
        }

        return $out;
    }

    public static function inertiaVersion(): string
    {
        return (string) (app(HandleInertiaRequests::class)->version(Request::create('/')) ?? '');
    }

    /** Status, redirect target and body with only the per-session noise removed (CSRF token). */
    public static function normalise(TestResponse $response): string
    {
        $body = $response->baseResponse instanceof BinaryFileResponse
            || $response->baseResponse instanceof StreamedResponse
            ? 'binary:'.md5((string) $response->streamedContent())
            : (string) $response->getContent();

        $body = preg_replace('/(name="csrf-token"\s+content=")[^"]*/', '$1', $body) ?? $body;
        $body = preg_replace('/"csrf_token"\s*:\s*"[^"]*"/', '"csrf_token":""', $body) ?? $body;

        return $response->getStatusCode()."\n".(string) $response->headers->get('Location')."\n".$body;
    }

    /**
     * Capability names a recipient-side viewer may read through the API (own list incl. group and managed views, the occasions
     * page, the viewer's own gift shopping). Giver-side capabilities are probed separately (see captureApi).
     *
     * @return list<string>
     */
    public static function apiSurfaces(): array
    {
        return ['wishlist_get_own_list', 'wishlist_list_occasions', 'wishlist_list_gift_shopping'];
    }

    /**
     * API paths per surface for a scenario. `giverProbes` are giver-side views the recipient must always get a 404 for.
     *
     * @param  array<string, mixed>  $ctx  scenario
     * @return array{surfaces: list<string>, giverProbes: list<string>}
     */
    public static function apiUrls(array $ctx): array
    {
        $owner = $ctx['owner']->id;
        $surfaces = ['/api/v1/wishlist/me', '/api/v1/wishlist/me?member='.$owner, '/api/v1/wishlist/occasions', '/api/v1/wishlist/gift-shopping'];
        $probes = ['/api/v1/wishlist/members/'.$owner.'/list'];
        // Wish pictures: a visible wish with a ready picture (both variants) and a wish of a group the viewer does not belong to.
        // The token-based link-preview reads are not captured: a token belongs to the one member who started it.
        $surfaces[] = '/api/v1/wishlist/wishes/'.$ctx['wish']->id.'/image?variant=full';
        $surfaces[] = '/api/v1/wishlist/wishes/'.$ctx['wish']->id.'/image?variant=thumb';
        $surfaces[] = '/api/v1/wishlist/wishes/'.self::hiddenWish($ctx)->id.'/image?variant=full';
        if (isset($ctx['group'])) {
            $surfaces[] = '/api/v1/wishlist/me?group='.$ctx['group']->id;
            $probes[] = '/api/v1/wishlist/groups/'.$ctx['group']->id.'/list';
        }

        return ['surfaces' => $surfaces, 'giverProbes' => $probes];
    }

    /**
     * Calls every API surface (and the giver-side probes) with a real wishlist:read token of $viewer and returns the
     * normalised JSON responses, keyed by path.
     *
     * @param  array<string, mixed>  $ctx  scenario
     * @return array<string, string>
     */
    public static function captureApi(object $test, User $viewer, array $ctx): array
    {
        if ($ctx['wish']->fresh()->image_path === null) {
            Storage::fake('local');
        }
        self::ensureImage($ctx['wish']);
        $urls = self::apiUrls($ctx);
        $out = [];
        foreach ([...$urls['surfaces'], ...$urls['giverProbes']] as $url) {
            app('auth')->forgetGuards();
            app()->forgetScopedInstances();
            app('cache')->store()->flush();
            $headers = ApiActor::headers($viewer, ['wishlist:read']);
            $out[$url] = self::normalise($test->getJson($url, $headers));
        }

        return $out;
    }

    /** Gives the wish a stored, ready picture on a fake disk (idempotent; the caller has faked the disk, so no real file is written). */
    public static function ensureImage(Wish $wish): void
    {
        $wish = $wish->fresh();
        if ($wish->image_status === 'ready' && $wish->image_path !== null && Storage::disk('local')->exists($wish->image_path)) {
            return;
        }
        $full = "wish-images/{$wish->id}/canary-full.jpg";
        $thumb = "wish-images/{$wish->id}/canary-thumb.jpg";
        Storage::disk('local')->put($full, 'FULL-'.$wish->id);
        Storage::disk('local')->put($thumb, 'THUMB-'.$wish->id);
        $wish->forceFill(['image_path' => $full, 'thumb_path' => $thumb, 'image_source' => 'uploaded', 'image_status' => 'ready'])->save();
    }

    /**
     * A wish with a ready picture on a shared-mode group list nobody of the scenario belongs to (found again by title, so repeated captures agree).
     *
     * @param  array<string, mixed>  $ctx
     */
    public static function hiddenWish(array $ctx): Wish
    {
        $wish = Wish::query()->where('title', 'Hidden group wish')->first();
        if ($wish === null) {
            $group = WishlistGroup::factory()->withMembers([User::factory()->withPreset(Preset::Parent)->create(['name' => 'Hanna Hidden'])])->shared()->create(['name' => 'Hidden group']);
            $wish = Wish::factory()->forGroup($group)->create(['title' => 'Hidden group wish']);
        }
        self::ensureImage($wish);

        return $wish;
    }

    /** The text a canary scan runs over: ISO timestamps removed so microsecond digits cannot collide. */
    public static function scannable(string $normalised): string
    {
        return preg_replace('/\d{4}-\d{2}-\d{2}T[\d:.]+Z?/', '', $normalised) ?? $normalised;
    }
}
