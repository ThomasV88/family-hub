<?php

namespace App\Http\Controllers\Settings;

use App\Access\Module;
use App\Api\ApiScopes;
use App\Api\Tokens\ApiTokenService;
use App\Http\Controllers\Controller;
use App\Models\ApiGrant;
use App\Support\SettingsSections;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Settings > Connected apps: the OAuth grants of AI assistants. Never shows or carries a token, code, client id or secret. */
final class ConnectedAppsController extends Controller
{
    public function index(Request $request, ApiTokenService $tokens): Response
    {
        $user = $request->user();
        $isAdmin = (bool) $user->is_admin;

        return Inertia::render('Settings/ConnectedApps', [
            'sections' => SettingsSections::for($user),
            'isAdmin' => $isAdmin,
            'apps' => $tokens->listOauth($user, $isAdmin)->map(fn (ApiGrant $g) => $this->row($g, $isAdmin))->values()->all(),
        ]);
    }

    public function destroy(Request $request, ApiTokenService $tokens, int $grant): JsonResponse|RedirectResponse
    {
        $user = $request->user();
        $found = ApiGrant::query()->where('kind', 'oauth')->whereKey($grant)->first();
        // A foreign id answers 404 for a member: no oracle for other members' connections.
        abort_if($found === null || (! $user->is_admin && (int) $found->user_id !== (int) $user->getKey()), 404);

        $count = 0;
        if ($found->revoked_at === null) {
            $tokens->revokeOauth($user, $found);
            $count = 1;
        }

        return $this->done($request, ['revoked' => $count], 'settings.connected_apps.toast.disconnected', ['count' => $count]);
    }

    public function revokeAll(Request $request, ApiTokenService $tokens): JsonResponse|RedirectResponse
    {
        $count = $tokens->revokeAllOauth($request->user());

        return $this->done($request, ['revoked' => $count], 'settings.connected_apps.toast.disconnected_all', ['count' => $count]);
    }

    /** @param array<string, mixed> $payload @param array<string, mixed> $params */
    private function done(Request $request, array $payload, string $toastKey, array $params): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json($payload)->header('Cache-Control', 'private, no-store');
        }

        return back(303)->with('toast', ['key' => $toastKey, 'params' => $params]);
    }

    /** @return array<string, mixed> */
    private function row(ApiGrant $g, bool $withHolder): array
    {
        $scopes = array_values((array) $g->scopes);
        $modules = [];
        foreach (Module::cases() as $module) {
            $read = in_array(ApiScopes::read($module), $scopes, true);
            $write = in_array(ApiScopes::write($module), $scopes, true);
            if ($read || $write) {
                $modules[] = ['key' => $module->value, 'sensitive' => $module->sensitive(), 'read' => $read, 'write' => $write];
            }
        }

        $row = [
            'id' => $g->getKey(),
            'name' => $g->profile?->display_name ?? $g->name,
            'platform' => $g->profile?->platform ?? 'other',
            'redirectHost' => $g->profile?->redirect_host,
            'modules' => $modules,
            'healthDocuments' => in_array(ApiScopes::DOCUMENTS, $scopes, true),
            'delete' => in_array(ApiScopes::DELETE, $scopes, true),
            'createdAt' => $g->created_at?->toIso8601String(),
            'lastUsedAt' => $g->last_used_at?->toIso8601String(),
            'revokedAt' => $g->revoked_at?->toIso8601String(),
        ];
        if ($withHolder) {
            $row['holder'] = ['id' => $g->user_id, 'name' => $g->holder?->name];
        }

        return $row;
    }
}
