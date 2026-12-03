<?php

namespace App\Api\Capabilities\Health;

use App\Api\CapabilityHandler;

/** Base of the per-kind record handlers: the kind is the only thing a subclass says. */
abstract class RecordHandler implements CapabilityHandler
{
    /** @return 'visit'|'allergy'|'medication'|'vaccination' */
    abstract protected function kind(): string;

    protected function recordKind(): RecordKind
    {
        return RecordKind::of($this->kind());
    }
}
