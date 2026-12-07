<?php

namespace App\Api\Capabilities\Meta;

use App\Access\AccessLevel;
use App\Api\Capability;
use App\Api\CapabilityList;
use App\Api\Resources\Meta\WhoAmIResource;

/** Capabilities about the API itself (no module). */
final class MetaCapabilities implements CapabilityList
{
    /** @return list<Capability> */
    public static function all(): array
    {
        return [
            new Capability(
                name: 'api_whoami',
                module: null,
                method: 'GET',
                uri: 'me',
                scopes: [],
                level: AccessLevel::None,
                handler: WhoAmI::class,
                description: 'Describe the token and its holder: name, language, scopes, expiry and, per module, the live level and the effective access (scope and level combined).',
                resource: WhoAmIResource::class,
                coversReason: 'API-only self-description of the token and its holder',
                readOnly: true,
            ),
        ];
    }
}
