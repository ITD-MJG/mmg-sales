<?php

namespace Database\Factories;

use App\Models\Activity;
use App\Models\ActivityEmail;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ActivityEmail>
 */
class ActivityEmailFactory extends Factory
{
    protected $model = ActivityEmail::class;

    public function definition(): array
    {
        return [
            'activity_id' => Activity::factory(),
            'user_id' => User::factory(),
            'to' => fake()->safeEmail(),
            'cc' => null,
            'subject' => fake()->sentence(),
            'body' => '<p>'.fake()->paragraph().'</p>',
            'sent_at' => now(),
        ];
    }
}
