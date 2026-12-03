<?php

namespace App\Api;

/** One module's capability definitions. Listed in CapabilityRegistry. */
interface CapabilityList
{
    /** @return list<Capability> */
    public static function all(): array;
}
