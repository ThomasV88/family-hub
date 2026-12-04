<?php

use Tests\Support\MedicalFixtures;
use Tests\Support\RecipeImportFixtures as F;

// REST API rows for the consent/notice capabilities (plan 17-29; real Bearer tokens per role, see EndpointMatrixTest).
// Literal statuses. Recipes: every preset with Recipes edit may acknowledge for itself, the guest preset (view only) may not.
// Health: no preset holds it; only the parent, granted Health edit and a person by the params closure, gets through.

$enabled = function (array $users): array {
    F::enableCodex();

    return [];
};

return [
    'api.recipes_acknowledge_import_notice' => [
        'method' => 'POST', 'uri' => '/api/v1/recipes/imports/notice', 'auth' => 'bearer', 'scopes' => ['recipes:write'],
        'params' => $enabled, 'data' => ['providers' => ['codex']],
        'expect' => ['guest' => 401, 'admin' => 403, 'parent' => 204, 'child' => 204, 'grandparent' => 204, 'guestPreset' => 403, 'noGrants' => 403],
    ],
    'api.health_set_ai_consent' => [
        'method' => 'PATCH', 'uri' => '/api/v1/health/people/{person}/ai-consent', 'auth' => 'bearer', 'scopes' => ['health:write'],
        'params' => fn (array $users): array => MedicalFixtures::matrixParent($users), 'data' => ['value' => true],
        'expect' => ['guest' => 401, 'admin' => 403, 'parent' => 200, 'child' => 403, 'grandparent' => 403, 'guestPreset' => 403, 'noGrants' => 403],
    ],
];
