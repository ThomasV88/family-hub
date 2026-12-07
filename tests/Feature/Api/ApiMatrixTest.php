<?php

use App\Access\Module;
use App\Access\Preset;
use App\Api\CapabilityRegistry;
use App\Models\ModulePermission;
use App\Models\User;
use Tests\Support\ApiActor;
use Tests\Support\ApiMatrix;

/**
 * Role x scope x level for EVERY registered capability, so each module plan is covered the moment it registers one.
 * Expectations come from tests/Support/ApiMatrix.php (literal levels), never from the code under test.
 */
function apimCapabilities(): array
{
    return app(CapabilityRegistry::class)->all();
}

function apimUsers(): array
{
    return [
        'admin' => User::factory()->admin()->create(),
        'parent' => User::factory()->withPreset(Preset::Parent)->create(),
        'child' => User::factory()->withPreset(Preset::Child)->create(),
        'grandparent' => User::factory()->withPreset(Preset::Grandparent)->create(),
        'guestPreset' => User::factory()->withPreset(Preset::Guest)->create(),
        'noGrants' => User::factory()->create(),
    ];
}

function apimSend($test, $cap, array $headers)
{
    // Different tokens in one test: drop the cached guard, scoped instances (ApiContext) and the throttle counters.
    app('auth')->forgetGuards();
    app()->forgetScopedInstances();
    app('cache')->store()->flush();

    return $test->json($cap->method, ApiMatrix::path($cap), [], $headers);
}

it('has module capabilities to iterate', function () {
    expect(array_filter(apimCapabilities(), fn ($c) => $c->module !== null))->not->toBeEmpty();
});

it('refuses a token without the module scope with insufficient_scope for every role', function () {
    $users = apimUsers();
    foreach (apimCapabilities() as $cap) {
        if ($cap->module === null) {
            continue;
        }
        foreach (ApiMatrix::roles() as $role) {
            $response = apimSend($this, $cap, ApiActor::headers($users[$role], ApiMatrix::foreignScopes($cap)));
            expect($response->getStatusCode())->toBe(403, "{$cap->name} as $role without scope")
                ->and($response->json('error.code'))->toBe('insufficient_scope', "{$cap->name} as $role without scope");
        }
    }
});

it('enforces the live level with the scope present, exactly as the literal table says', function () {
    $users = apimUsers();
    foreach (apimCapabilities() as $cap) {
        if ($cap->module === null) {
            continue;
        }
        foreach (ApiMatrix::roles() as $role) {
            $response = apimSend($this, $cap, ApiActor::headers($users[$role], ApiMatrix::scopesFor($cap)));
            if (ApiMatrix::roleMayRun($role, $cap)) {
                expect($response->getStatusCode())->not->toBe(401, "{$cap->name} as $role")
                    ->and($response->getStatusCode())->not->toBe(403, "{$cap->name} as $role gate must pass");
            } else {
                expect($response->getStatusCode())->toBe(403, "{$cap->name} as $role")
                    ->and($response->json('error.code'))->toBe('forbidden', "{$cap->name} as $role");
            }
        }
    }
});

it('refuses the same token on the next call after the member is demoted', function () {
    $parent = User::factory()->withPreset(Preset::Parent)->create();
    $headers = ApiActor::headers($parent, ['todo:read']);
    $cap = app(CapabilityRegistry::class)->find('todo_list_tasks');

    expect(apimSend($this, $cap, $headers)->getStatusCode())->toBe(200);

    ModulePermission::where('user_id', $parent->id)->where('module', Module::Todo->value)->update(['level' => 0]);

    $response = apimSend($this, $cap, $headers);
    expect($response->getStatusCode())->toBe(403)->and($response->json('error.code'))->toBe('forbidden');
});
