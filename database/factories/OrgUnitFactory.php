<?php

namespace Database\Factories;

use App\Models\OrgUnit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OrgUnit>
 */
class OrgUnitFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->words(2, true),
            'see_all' => false,
            'is_active' => true,
            'sort' => 0,
        ];
    }

    public function seeAll(): static
    {
        return $this->state(fn (array $attributes): array => ['see_all' => true]);
    }
}
