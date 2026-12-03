<?php

use App\Api\Tokens\ApiClientProvisioner;
use App\Api\Tokens\ApiTokenService;
use App\Api\Tokens\Lifetime;

$nonAdmins = ['parent' => 403, 'child' => 403, 'grandparent' => 403, 'guestPreset' => 403, 'noGrants' => 403];

return [
    'settings.api_access' => [
        'method' => 'GET',
        'uri' => '/settings/api-access',
        'expect' => ['guest' => 302, 'admin' => 200] + $nonAdmins,
    ],
    'settings.api_access.openapi' => [
        'method' => 'GET',
        'uri' => '/settings/api-access/openapi.json',
        'expect' => ['guest' => 302, 'admin' => 200] + $nonAdmins,
    ],
    'settings.api_access.tokens.store' => [
        'method' => 'POST',
        'uri' => '/settings/api-access/tokens',
        'data' => function () {
            app(ApiClientProvisioner::class)->ensure();

            return ['name' => 'Matrix token', 'scopes' => ['todo:read'], 'lifetime' => 'd90'];
        },
        'expect' => ['guest' => 302, 'admin' => 201] + $nonAdmins,
    ],
    'settings.api_access.tokens.destroy' => [
        'method' => 'DELETE',
        'uri' => '/settings/api-access/tokens/{grant}',
        'params' => function (array $users): array {
            app(ApiClientProvisioner::class)->ensure();
            $issued = app(ApiTokenService::class)->issue($users['admin'], 'Matrix grant', ['todo:read'], Lifetime::D30);

            return ['grant' => $issued->grant->getKey()];
        },
        'expect' => ['guest' => 302, 'admin' => 303] + $nonAdmins,
    ],
    'settings.api_access.tokens.revoke_all' => [
        'method' => 'POST',
        'uri' => '/settings/api-access/tokens/revoke-all',
        'expect' => ['guest' => 302, 'admin' => 303] + $nonAdmins,
    ],
    'settings.api_access.mode' => [
        'method' => 'PUT',
        'uri' => '/settings/api-access/mode',
        'data' => ['mode' => 'sensitive_off'],
        'expect' => ['guest' => 302, 'admin' => 303] + $nonAdmins,
    ],
];
