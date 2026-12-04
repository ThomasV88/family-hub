<?php

namespace App\Http\Controllers\Oauth;

use App\Audit\AuditEvent;
use App\Audit\AuditLogger;
use App\Http\Controllers\Controller;
use App\Oauth\ClientRegistry;
use App\Oauth\RedirectAllowlist;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Restricted Dynamic Client Registration (RFC 7591 subset). Public clients only, redirect URIs from the allowlist,
 * display name from our config; client_name and every other field are ignored.
 */
class RegisterController extends Controller
{
    public function __invoke(Request $request, RedirectAllowlist $allowlist, ClientRegistry $registry, AuditLogger $audit): JsonResponse
    {
        if (! config('oauth.dcr.enabled')) {
            return response()->json(['error' => 'not_found'], 404);
        }

        $body = $request->isJson() ? json_decode((string) $request->getContent(), true) : null;
        if (! is_array($body) || array_is_list($body) && $body !== []) {
            return $this->error('invalid_client_metadata');
        }

        $method = $body['token_endpoint_auth_method'] ?? 'none';
        if ($method !== 'none') {
            return $this->error('invalid_client_metadata');
        }

        $uris = $body['redirect_uris'] ?? null;
        if (! is_array($uris) || ! array_is_list($uris) || $uris === [] || count($uris) > (int) config('oauth.dcr.max_redirect_uris')) {
            return $this->error('invalid_redirect_uri');
        }
        $platforms = array_unique(array_map(fn ($uri) => $allowlist->platformFor($uri), $uris), SORT_REGULAR);
        if (count($platforms) !== 1 || $platforms[0] === null) {
            return $this->error('invalid_redirect_uri');
        }
        $platform = (string) $platforms[0];

        if (($retry = $this->retryAfter()) !== null) {
            return response()->json(['error' => 'temporarily_unavailable'], 429, ['Retry-After' => $retry]);
        }

        $client = $registry->register($platform, $uris, 'dcr');
        $audit->record(AuditEvent::OauthClientRegistered, null, ['client' => (string) $client->getKey(), 'platform' => $platform, 'source' => 'dcr']);

        return response()->json([
            'client_id' => (string) $client->getKey(),
            'client_id_issued_at' => $client->created_at?->getTimestamp() ?? time(),
            'redirect_uris' => array_values($uris),
            'token_endpoint_auth_method' => 'none',
            'grant_types' => ['authorization_code', 'refresh_token'],
            'response_types' => ['code'],
            'client_name' => (string) config("oauth.platforms.$platform.name"),
        ], 201, ['Cache-Control' => 'no-store'], JSON_UNESCAPED_SLASHES);
    }

    private function error(string $code): JsonResponse
    {
        return response()->json(['error' => $code], 400);
    }

    /** Seconds until the oldest counted client leaves its window when a global cap is hit, else null. */
    private function retryAfter(): ?int
    {
        $window = now()->subHour();
        $hourly = ClientRegistry::dcrQuery()->where('registered_at', '>', $window);
        $waits = [];

        if ($hourly->count() >= (int) config('oauth.dcr.per_hour')) {
            $oldest = (clone $hourly)->min('registered_at');
            $waits[] = now()->diffInSeconds(Carbon::parse($oldest)->addHour(), false);
        }

        $pending = ClientRegistry::pending();
        if ($pending->count() >= (int) config('oauth.dcr.max_pending')) {
            $oldest = (clone $pending)->min('registered_at');
            $waits[] = now()->diffInSeconds(Carbon::parse($oldest)->addMinutes((int) config('oauth.dcr.prune_pending_minutes')), false);
        }

        return $waits === [] ? null : (int) max(1, min(3600, ceil(min($waits))));
    }
}
