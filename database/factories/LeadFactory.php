<?php

namespace Database\Factories;

use App\Models\Customer;
use App\Models\Lead;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Lead>
 */
class LeadFactory extends Factory
{
    protected $model = Lead::class;

    public function definition(): array
    {
        return [
            'title' => fake()->randomElement([
                'Cardiology Equipment Inquiry',
                'Radiology Supply Enquiry',
                'New Clinic Setup',
                'Pharmacy Restock Request',
                'Lab Reagent Interest',
            ]).' - '.fake()->city(),
            'customer_name' => fake('id_ID')->company(),
            'email' => fake()->unique()->safeEmail(),
            'phone' => fake('id_ID')->phoneNumber(),
            'status' => fake()->randomElement(['new', 'prospect']),
            'category' => fake()->randomElement([Lead::CATEGORY_INSTRUMENTS, Lead::CATEGORY_REAGENTS]),
            'source' => fake()->randomElement(['website', 'referral', 'cold_call', 'trade_show', 'partner', 'other']),
            'priority' => fake()->randomElement(['low', 'medium', 'high', 'urgent']),
            'notes' => fake()->paragraph(),
            'customer_id' => Customer::factory(),
        ];
    }

    public function status(string $status): static
    {
        return $this->state(fn () => ['status' => $status]);
    }

    public function disqualified(): static
    {
        return $this->state(fn () => [
            'status' => Lead::LOST_STATUS,
            'disqualified_at' => now(),
        ]);
    }
}
