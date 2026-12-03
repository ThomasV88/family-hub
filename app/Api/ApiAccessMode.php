<?php

namespace App\Api;

use App\Access\Module;

/** The admin kill switch (TOK-05): everything on, sensitive modules (finance, health) off, or the whole API off. */
enum ApiAccessMode: string
{
    case On = 'on';
    case SensitiveOff = 'sensitive_off';
    case Off = 'off';

    /** Meta capabilities (no module) are allowed unless the whole API is off. */
    public function allowsModule(?Module $module): bool
    {
        return match ($this) {
            self::Off => false,
            self::SensitiveOff => ! ($module?->sensitive() ?? false),
            self::On => true,
        };
    }
}
