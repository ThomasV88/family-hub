<?php

namespace App\Models;

use Database\Factories\ShoppingShareLinkFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A named, revocable public link to one shopping list. Only the token hash is stored. Written by ShareLinkService. */
class ShoppingShareLink extends Model
{
    /** @use HasFactory<ShoppingShareLinkFactory> */
    use HasFactory;

    /** @var list<string> */
    protected $fillable = [];

    /** @var list<string> */
    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return [
            'last_used_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
        ];
    }

    public function list(): BelongsTo
    {
        return $this->belongsTo(ShoppingList::class, 'list_id');
    }

    public function isActive(): bool
    {
        return $this->revoked_at === null;
    }
}
