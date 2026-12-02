<?php

namespace Database\Factories;

use App\Models\ShoppingList;
use App\Models\ShoppingShareLink;
use App\Shopping\Share\ShareLinkService;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ShoppingShareLink>
 */
class ShoppingShareLinkFactory extends Factory
{
    protected $model = ShoppingShareLink::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'list_id' => ShoppingList::factory(),
            'token_hash' => ShareLinkService::hashToken(ShareLinkService::newToken()),
            'name' => fake()->firstName(),
            'created_by' => fn (array $attrs) => ShoppingList::query()->whereKey($attrs['list_id'])->value('creator_id'),
        ];
    }

    /** A link whose plaintext token is known to the test. */
    public function withToken(string $token): static
    {
        return $this->state(fn () => ['token_hash' => ShareLinkService::hashToken($token)]);
    }

    public function revoked(): static
    {
        return $this->state(fn () => ['revoked_at' => now()]);
    }
}
