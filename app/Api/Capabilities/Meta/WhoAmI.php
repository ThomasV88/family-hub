<?php

namespace App\Api\Capabilities\Meta;

use App\Access\AccessGate;
use App\Access\Module;
use App\Api\ApiContext;
use App\Api\ApiFile;
use App\Api\ApiScopes;
use App\Api\CapabilityHandler;
use App\Api\Resources\Meta\WhoAmIResource;
use App\Models\User;

/**
 * Reports what the token can really do: per module the live level (AccessGate) and the effective access, which is the token's
 * scope AND that level. A token of an administrator without module grants therefore shows `none` everywhere.
 */
class WhoAmI implements CapabilityHandler
{
    public function __construct(private readonly AccessGate $gate) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $context = app(ApiContext::class);
        $levels = $this->gate->levels($user);

        $modules = [];
        foreach (Module::cases() as $module) {
            $level = $levels[$module->value];
            $canWrite = $context->has(ApiScopes::write($module)) && $level === 'edit';
            $canRead = $context->has(ApiScopes::read($module)) && $level !== 'none';
            $modules[$module->value] = ['level' => $level, 'access' => $canWrite ? 'write' : ($canRead ? 'read' : 'none')];
        }

        return WhoAmIResource::make(
            (int) $user->getKey(),
            (string) $user->name,
            $user->preferredLocale() ?? 'en',
            $context->scopes,
            $context->grant->expires_at?->toIso8601String(),
            $modules,
        );
    }
}
