<?php

namespace Database\Factories;

use App\Enums\AirplaySiteCategory;
use App\Models\AirplaySite;
use App\Models\Label;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AirplaySite>
 */
class AirplaySiteFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'label_id' => Label::factory(),
            'domain' => fake()->unique()->domainName(),
            'category' => AirplaySiteCategory::Radio,
            'decided_by' => AirplaySite::BY_USER,
        ];
    }
}
