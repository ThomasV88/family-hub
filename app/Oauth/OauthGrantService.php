<?php

namespace App\Oauth;

use App\Api\ApiScopes;
use App\Api\Tokens\Lifetime;
use App\Audit\AuditEvent;
use App\Audit\AuditLogger;
use App\Models\ApiGrant;
use App\Models\User;
use App\Notifications\ApiConnectedNotification;
use Illuminate\Support\Facades\DB;
use Laravel\Passport\Client;

/**
 * Records an approved OAuth consent: the ONE active api_grants row per (member, client) with exactly the chosen scopes.
 * The tokens themselves are issued later by the token endpoint and are intersected with this row on every request.
 */
class OauthGrantService
{
    public function __construct(private readonly AuditLogger $audit, private readonly ClientRegistry $clients) {}

    /**
     * @param  list<string>  $scopes  includes `mcp:use`
     */
    public function grant(User $member, Client $client, array $scopes): ApiGrant
    {
        $scopes = array_values(array_unique($scopes));
        $clientId = (string) $client->getKey();
        $profile = $this->clients->profileFor($clientId);
        $name = $profile?->display_name ?? mb_substr((string) $client->name, 0, 60);

        $grant = DB::transaction(function () use ($member, $clientId, $name, $scopes, $profile) {
            $grant = ApiGrant::query()
                ->where('kind', 'oauth')->where('user_id', $member->getKey())->where('client_id', $clientId)
                ->whereNull('revoked_at')->lockForUpdate()->first();

            if ($grant === null) {
                $grant = (new ApiGrant)->forceFill([
                    'user_id' => $member->getKey(),
                    'created_by_id' => $member->getKey(),
                    'token_id' => null,
                    'client_id' => $clientId,
                    'kind' => 'oauth',
                    'name' => $name,
                    'scopes' => $scopes,
                    'lifetime' => Lifetime::Unlimited,
                    'expires_at' => null,
                ]);
            } else {
                $grant->forceFill(['scopes' => $scopes, 'name' => $name]);
            }
            $grant->save();

            $this->clients->markConsent($clientId);
            $this->audit->record(AuditEvent::OauthConnected, $member, [
                'grant' => $grant->getKey(),
                'client' => $clientId,
                'platform' => $profile?->platform ?? 'other',
                'scopes' => count($scopes),
                'sensitive' => array_intersect($scopes, [...ApiScopes::sensitive(), ApiScopes::DELETE]) !== [] ? '1' : '0',
            ], $member);

            return $grant;
        });

        // After the commit; never the redirect path, a code or a token.
        $member->notify(new ApiConnectedNotification($name, (string) ($profile?->redirect_host ?? ''), $scopes));

        return $grant;
    }
}
