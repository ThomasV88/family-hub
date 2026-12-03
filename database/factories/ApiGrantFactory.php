<?php

namespace Database\Factories;

use App\Api\Tokens\Lifetime;
use App\Models\ApiGrant;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<ApiGrant>
 */
class ApiGrantFactory extends Factory
{
    protected $model = ApiGrant::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->admin(),
            'created_by_id' => fn (array $attrs) => $attrs['user_id'],
            'token_id' => Str::random(80),
            'kind' => 'personal',
            'name' => fake()->word(),
            'scopes' => ['todo:read'],
            'lifetime' => Lifetime::D30,
            'expires_at' => now()->addDays(30),
        ];
    }
}
