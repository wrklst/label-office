<?php

namespace Database\Factories;

use App\Models\Label;
use App\Models\LinkPage;
use App\Models\Release;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LinkPage>
 */
class LinkPageFactory extends Factory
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
            'release_id' => Release::factory(),
            'code' => fn (): string => LinkPage::newCode(),
            'color' => LinkPage::DEFAULT_COLOR,
            'entries' => [
                ['platform' => 'bandcamp', 'url' => 'https://example.bandcamp.com/album/example-release', 'label' => null],
            ],
        ];
    }
}
