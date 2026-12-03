<?php

namespace App\Api;

/** An allowlisted output shape. Each resource also has a static make(...) returning a plain array (never toArray()). */
interface ApiResource
{
    /** @return array<string, string> field => JSON type, used by OpenAPI */
    public static function schema(): array;
}
