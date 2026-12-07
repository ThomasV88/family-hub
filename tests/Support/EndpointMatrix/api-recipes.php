<?php

use App\Models\RecipeImport;
use Illuminate\Support\Facades\Queue;
use Tests\Support\RecipeFixtures;

// REST API rows for the Recipes module (real Bearer tokens per role, see EndpointMatrixTest). Literal statuses.
// The parent authors a shared recipe: child and grandparent (Recipes edit, not the author) may read and mark it, not change it.
// The guest preset holds Recipes view only: every API write needs Edit, so it is refused (the web lets it tick and favourite).
$shared = fn (array $users) => ['recipe' => RecipeFixtures::sharedRecipe($users['parent'])->id];
$withLines = function (array $users) {
    $recipe = RecipeFixtures::sharedRecipe($users['parent']);

    return ['recipe' => $recipe->id, 'ingredient' => $recipe->ingredients()->value('id'), 'step' => $recipe->steps()->value('id')];
};
$own = function (array $users) {
    Queue::fake();

    return ['import' => RecipeImport::factory()->failed()->create(['user_id' => $users['parent']->id])->id];
};

$read = ['guest' => 401, 'admin' => 403, 'parent' => 200, 'child' => 200, 'grandparent' => 200, 'guestPreset' => 200, 'noGrants' => 403];
$mark = ['guest' => 401, 'admin' => 403, 'parent' => 204, 'child' => 204, 'grandparent' => 204, 'guestPreset' => 403, 'noGrants' => 403];
$authorOnly = fn (int $ok) => ['guest' => 401, 'admin' => 403, 'parent' => $ok, 'child' => 403, 'grandparent' => 403, 'guestPreset' => 403, 'noGrants' => 403];
$ownerOnly = fn (int $ok) => ['guest' => 401, 'admin' => 403, 'parent' => $ok, 'child' => 404, 'grandparent' => 404, 'guestPreset' => 403, 'noGrants' => 403];
$shopping = ['guest' => 401, 'admin' => 403, 'parent' => 200, 'child' => 200, 'grandparent' => 200, 'guestPreset' => 403, 'noGrants' => 403];
$form = ['title' => 'Matrix soup', 'visibility' => 'private', 'ingredients' => [['name' => 'Water', 'quantity' => '1']], 'steps' => [['body' => 'Boil it.']]];

return [
    'api.recipes_list_recipes' => ['method' => 'GET', 'uri' => '/api/v1/recipes', 'auth' => 'bearer', 'scopes' => ['recipes:read'], 'expect' => $read],
    'api.recipes_get_recipe' => ['method' => 'GET', 'uri' => '/api/v1/recipes/{recipe}', 'auth' => 'bearer', 'scopes' => ['recipes:read'], 'params' => $shared, 'expect' => $read],
    'api.recipes_create_recipe' => [
        'method' => 'POST', 'uri' => '/api/v1/recipes', 'auth' => 'bearer', 'scopes' => ['recipes:write'], 'data' => $form,
        'expect' => ['guest' => 401, 'admin' => 403, 'parent' => 201, 'child' => 201, 'grandparent' => 201, 'guestPreset' => 403, 'noGrants' => 403],
    ],
    'api.recipes_update_recipe' => ['method' => 'PATCH', 'uri' => '/api/v1/recipes/{recipe}', 'auth' => 'bearer', 'scopes' => ['recipes:write'], 'params' => $shared, 'data' => $form, 'expect' => $authorOnly(200)],
    'api.recipes_delete_recipe' => ['method' => 'DELETE', 'uri' => '/api/v1/recipes/{recipe}', 'auth' => 'bearer', 'scopes' => ['recipes:write', 'delete'], 'params' => $shared, 'expect' => $authorOnly(204)],
    'api.recipes_set_visibility' => ['method' => 'PUT', 'uri' => '/api/v1/recipes/{recipe}/visibility', 'auth' => 'bearer', 'scopes' => ['recipes:write'], 'params' => $shared, 'data' => ['visibility' => 'private'], 'expect' => $authorOnly(200)],
    'api.recipes_tick_ingredient' => [
        'method' => 'POST', 'uri' => '/api/v1/recipes/{recipe}/ingredients/tick', 'auth' => 'bearer', 'scopes' => ['recipes:write'],
        'params' => $withLines, 'data' => fn (array $u, array $p) => ['ingredient_id' => $p['ingredient'], 'ticked' => true], 'expect' => $mark,
    ],
    'api.recipes_mark_step' => [
        'method' => 'POST', 'uri' => '/api/v1/recipes/{recipe}/steps/done', 'auth' => 'bearer', 'scopes' => ['recipes:write'],
        'params' => $withLines, 'data' => fn (array $u, array $p) => ['step_id' => $p['step'], 'done' => true], 'expect' => $mark,
    ],
    'api.recipes_set_favourite' => ['method' => 'PUT', 'uri' => '/api/v1/recipes/{recipe}/favourite', 'auth' => 'bearer', 'scopes' => ['recipes:write'], 'params' => $shared, 'data' => ['favourite' => true], 'expect' => $mark],
    'api.recipes_set_note' => ['method' => 'PUT', 'uri' => '/api/v1/recipes/{recipe}/note', 'auth' => 'bearer', 'scopes' => ['recipes:write'], 'params' => $shared, 'data' => ['note' => 'Less salt'], 'expect' => $mark],
    'api.recipes_set_servings' => ['method' => 'PUT', 'uri' => '/api/v1/recipes/{recipe}/servings', 'auth' => 'bearer', 'scopes' => ['recipes:write'], 'params' => $shared, 'data' => ['servings' => 6], 'expect' => $mark],
    'api.recipes_reset_progress' => ['method' => 'POST', 'uri' => '/api/v1/recipes/{recipe}/progress/reset', 'auth' => 'bearer', 'scopes' => ['recipes:write'], 'params' => $shared, 'expect' => $mark],
    'api.recipes_preview_shopping' => ['method' => 'GET', 'uri' => '/api/v1/recipes/{recipe}/shopping', 'auth' => 'bearer', 'scopes' => ['recipes:read', 'shopping:read'], 'params' => $shared, 'expect' => $shopping],
    'api.recipes_add_to_shopping' => [
        'method' => 'POST', 'uri' => '/api/v1/recipes/{recipe}/shopping', 'auth' => 'bearer', 'scopes' => ['recipes:read', 'shopping:write'], 'params' => $shared,
        'data' => ['target' => 'new', 'name' => 'Matrix list', 'items' => [['name' => 'Tomato', 'quantity' => '2']]], 'expect' => $shopping,
    ],
    // No AI agent is runnable here, so a start by an editor ends in the 409 "unavailable" answer (as in the web matrix).
    'api.recipes_start_import' => [
        'method' => 'POST', 'uri' => '/api/v1/recipes/imports', 'auth' => 'bearer', 'scopes' => ['recipes:write'],
        'data' => ['url' => 'https://recipes.example/matrix'],
        'expect' => ['guest' => 401, 'admin' => 403, 'parent' => 409, 'child' => 409, 'grandparent' => 409, 'guestPreset' => 403, 'noGrants' => 403],
    ],
    'api.recipes_get_import' => ['method' => 'GET', 'uri' => '/api/v1/recipes/imports/{import}', 'auth' => 'bearer', 'scopes' => ['recipes:write'], 'params' => $own, 'expect' => $ownerOnly(200)],
    'api.recipes_cancel_import' => ['method' => 'POST', 'uri' => '/api/v1/recipes/imports/{import}/cancel', 'auth' => 'bearer', 'scopes' => ['recipes:write'], 'params' => $own, 'expect' => $ownerOnly(204)],
    'api.recipes_delete_import' => ['method' => 'DELETE', 'uri' => '/api/v1/recipes/imports/{import}', 'auth' => 'bearer', 'scopes' => ['recipes:write', 'delete'], 'params' => $own, 'expect' => $ownerOnly(204)],
];
