<?php

namespace App\Http\Controllers\Settings;

use App\Access\AccessGate;
use App\Access\Module;
use App\Api\ApiAccess;
use App\Api\ApiAccessMode;
use App\Api\ApiScopes;
use App\Api\Tokens\ApiTokenService;
use App\Api\Tokens\Lifetime;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\StoreApiTokenRequest;
use App\Models\ApiGrant;
use App\Support\SettingsSections;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Settings > API access: family-admin token administration. The plaintext token only ever leaves in the store response. */
final class ApiAccessController extends Controller
{
    public function index(Request $request, ApiTokenService $tokens, ApiAccess $access, AccessGate $gate): Response
    {
        $user = $request->user();

        return Inertia::render('Settings/ApiAccess', [
            'sections' => SettingsSections::for($user),
            'tokens' => $tokens->list($user)->map(fn (ApiGrant $g) => $this->row($g))->all(),
            'scopeCatalogue' => $this->catalogue(),
            'ownLevels' => $gate->levels($user),
            'lifetimes' => array_map(fn (Lifetime $l) => $l->value, Lifetime::cases()),
            'mode' => $access->mode()->value,
        ]);
    }

    /** 201 JSON with the one-time token. No session, flash or Inertia prop ever sees it. */
    public function store(StoreApiTokenRequest $request, ApiTokenService $tokens): JsonResponse
    {
        $issued = $tokens->create(
            $request->user(),
            (string) $request->validated('name'),
            $request->scopeList(),
            Lifetime::from($request->validated('lifetime')),
        );

        return response()->json(['grant' => $this->row($issued->grant->loadMissing('holder:id,name')), 'token' => $issued->plainText], 201)
            ->header('Cache-Control', 'private, no-store');
    }

    public function destroy(Request $request, ApiTokenService $tokens, int $grant): JsonResponse|RedirectResponse
    {
        $found = $tokens->findGrant($grant) ?? abort(404);
        $tokens->revoke($request->user(), $found);

        return $this->done($request, ['revoked' => 1], 'settings.api.toast.revoked');
    }

    public function revokeAll(Request $request, ApiTokenService $tokens): JsonResponse|RedirectResponse
    {
        $count = $tokens->revokeAll($request->user());

        return $this->done($request, ['revoked' => $count], 'settings.api.toast.revoked_all', ['count' => $count]);
    }

    public function mode(Request $request, ApiAccess $access): JsonResponse|RedirectResponse
    {
        $data = $request->validate(['mode' => ['required', 'string', Rule::enum(ApiAccessMode::class)]]);
        $access->set($request->user(), ApiAccessMode::from($data['mode']));

        return $this->done($request, ['mode' => $access->mode()->value], 'settings.api.toast.mode_saved');
    }

    /** @param array<string, mixed> $payload @param array<string, mixed> $params */
    private function done(Request $request, array $payload, string $toastKey, array $params = []): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json($payload)->header('Cache-Control', 'private, no-store');
        }

        return back(303)->with('toast', ['key' => $toastKey, 'params' => $params]);
    }

    /** @return array<string, mixed> */
    private function row(ApiGrant $g): array
    {
        return [
            'id' => $g->getKey(),
            'holder' => $g->holder?->name,
            'name' => $g->name,
            'scopes' => array_values((array) $g->scopes),
            'lifetime' => $g->lifetime->value,
            'created_at' => $g->created_at?->toIso8601String(),
            'last_used_at' => $g->last_used_at?->toIso8601String(),
            'expires_at' => $g->expires_at?->toIso8601String(),
            'revoked_at' => $g->revoked_at?->toIso8601String(),
        ];
    }

    /** @return list<array{module: string, sensitive: bool, scopes: list<string>}> */
    private function catalogue(): array
    {
        $out = [];
        foreach ([Module::Todo, Module::Shopping, Module::Recipes, Module::Wishlist, Module::Finance, Module::Health] as $module) {
            $out[] = ['module' => $module->value, 'sensitive' => $module->sensitive(), 'scopes' => ApiScopes::forModule($module)];
        }

        return $out;
    }
}
