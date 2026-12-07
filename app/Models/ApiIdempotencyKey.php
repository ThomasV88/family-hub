<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;

/** The stored result of one idempotent write (status null = still running). The response is encrypted at rest and never logged. */
class ApiIdempotencyKey extends Model
{
    use Prunable;

    public const UPDATED_AT = null;

    /** @var list<string> */
    protected $fillable = [];

    /** @var list<string> */
    protected $hidden = ['response'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['response' => 'encrypted', 'status' => 'integer', 'created_at' => 'datetime'];
    }

    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<', now()->subHours(24));
    }
}
