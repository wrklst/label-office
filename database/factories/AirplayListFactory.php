<?php

namespace Database\Factories;

use App\Models\AirplayList;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AirplayList>
 */
class AirplayListFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'society' => 'IMRO',
            'title' => 'Unmatched Performances',
            'url' => 'https://imro.ie/wp-content/uploads/'.fake()->unique()->slug().'/Unmatched-Performances.pdf',
            'url_hash' => fn (array $attributes): string => sha1($attributes['url']),
        ];
    }
}
