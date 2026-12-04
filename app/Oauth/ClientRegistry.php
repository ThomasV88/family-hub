<?php

namespace App\Oauth;

use App\Models\OauthClientProfile;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Laravel\Passport\Client;
use Laravel\Passport\ClientRepository;

/** Creates OAuth clients and their profile rows. The display name always comes from our config, never from the caller. */
class ClientRegistry
{
    public function __construct(private ClientRepository $clients) {}

    /**
     * A public authorization-code client (PKCE, no secret) plus its profile.
     *
     * @param  list<string>  $redirectUris
     */
    public function register(string $platform, array $redirectUris, string $source, ?string $displayName = null): Client
    {
        $name = $displayName ?? (string) config("oauth.platforms.$platform.name", 'Other app');
        $name = mb_substr($name, 0, 60);

        return DB::transaction(function () use ($platform, $redirectUris, $source, $name): Client {
            $client = $this->clients->createAuthorizationCodeGrantClient($name, array_values($redirectUris), false);

            OauthClientProfile::query()->forceCreate([
                'client_id' => $client->getKey(),
                'platform' => $platform,
                'display_name' => $name,
                'source' => $source,
                'redirect_host' => RedirectAllowlist::hostOf((string) ($redirectUris[0] ?? '')),
                'registered_at' => now(),
            ]);

            return $client;
        });
    }

    public function profileFor(string $clientId): ?OauthClientProfile
    {
        return OauthClientProfile::query()->find($clientId);
    }

    public function markConsent(string $clientId): void
    {
        OauthClientProfile::query()->whereKey($clientId)->update(['last_consent_at' => now()]);
    }

    public static function dcrQuery(): Builder
    {
        return OauthClientProfile::query()->where('source', 'dcr');
    }

    /** DCR clients that never got a grant or a token: the ones the pending cap counts and the prune may delete. */
    public static function pending(): Builder
    {
        return OauthClientProfile::query()
            ->where('source', 'dcr')
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('api_grants')->whereColumn('api_grants.client_id', 'oauth_client_profiles.client_id'))
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('oauth_access_tokens')->whereColumn('oauth_access_tokens.client_id', 'oauth_client_profiles.client_id'));
    }
}
