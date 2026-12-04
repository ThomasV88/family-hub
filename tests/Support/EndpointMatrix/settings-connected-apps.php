<?php

use App\Api\Tokens\ApiClientProvisioner;
use Tests\Support\OauthTokens;

// Only the admin may use these by default (api_access is off for every other role); the member-with-API-access
// case is covered in tests/Feature/Settings/ConnectedAppsPageTest.php.
$nonAdmins = ['parent' => 403, 'child' => 403, 'grandparent' => 403, 'guestPreset' => 403, 'noGrants' => 403];

return [
    'settings.connected_apps' => [
        'method' => 'GET',
        'uri' => '/settings/connected-apps',
        'expect' => ['guest' => 302, 'admin' => 200] + $nonAdmins,
    ],
    'settings.connected_apps.destroy' => [
        'method' => 'DELETE',
        'uri' => '/settings/connected-apps/{grant}',
        'params' => function (array $users): array {
            app(ApiClientProvisioner::class)->ensure();
            $grant = OauthTokens::grant($users['admin'], OauthTokens::client(), ['mcp:use', 'todo:read']);

            return ['grant' => $grant->getKey()];
        },
        'expect' => ['guest' => 302, 'admin' => 303] + $nonAdmins,
    ],
    'settings.connected_apps.revoke_all' => [
        'method' => 'POST',
        'uri' => '/settings/connected-apps/revoke-all',
        'expect' => ['guest' => 302, 'admin' => 303] + $nonAdmins,
    ],
];
