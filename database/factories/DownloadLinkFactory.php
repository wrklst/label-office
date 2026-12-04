<?php

namespace Database\Factories;

use App\Models\DownloadLink;
use App\Models\Label;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<DownloadLink>
 */
class DownloadLinkFactory extends Factory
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
            'token' => Str::random(40),
            'disk' => 'local',
            'release_ids' => [],
            'expires_at' => now()->addDays(DownloadLink::DAYS),
        ];
    }
}
