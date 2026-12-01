<?php

namespace Database\Factories;

use App\Models\Invoice;
use App\Models\Label;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Invoice>
 */
class InvoiceFactory extends Factory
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
            'number' => 'RE-'.fake()->unique()->numberBetween(1000, 9999),
            'issued_on' => '2026-05-04',
            'recipient' => 'Example Distribution GmbH',
            'net_total' => '25.00',
            'status' => 'open',
        ];
    }
}
