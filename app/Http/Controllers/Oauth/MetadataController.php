<?php

namespace App\Http\Controllers\Oauth;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

/** RFC 9728 / RFC 8414 documents. Every URL is built from config('app.url'), never from the request. */
class MetadataController extends Controller
{
    public function protectedResource(): JsonResponse
    {
        return $this->document([
            'resource' => $this->base().config('oauth.resource_path'),
            'authorization_servers' => [$this->base()],
            'scopes_supported' => [config('oauth.scope')],
            'bearer_methods_supported' => ['header'],
            'resource_name' => (string) config('app.name'),
        ]);
    }

    public function authorizationServer(): JsonResponse
    {
        $base = $this->base();
        $doc = [
            'issuer' => $base,
            'authorization_endpoint' => $base.'/oauth/authorize',
            'token_endpoint' => $base.'/oauth/token',
        ];
        if (config('oauth.dcr.enabled')) {
            $doc['registration_endpoint'] = $base.'/oauth/register';
        }

        return $this->document($doc + [
            'response_types_supported' => ['code'],
            'grant_types_supported' => ['authorization_code', 'refresh_token'],
            'code_challenge_methods_supported' => ['S256'],
            'token_endpoint_auth_methods_supported' => ['none', 'client_secret_basic', 'client_secret_post'],
            'scopes_supported' => [config('oauth.scope')],
        ]);
    }

    private function base(): string
    {
        return rtrim((string) config('app.url'), '/');
    }

    /** @param array<string, mixed> $doc */
    private function document(array $doc): JsonResponse
    {
        return response()->json($doc, 200, ['Cache-Control' => 'public, max-age=300'], JSON_UNESCAPED_SLASHES);
    }
}
