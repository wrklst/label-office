<?php

namespace Database\Factories;

use App\Enums\ArtistFileKind;
use App\Models\Artist;
use App\Models\ArtistFile;
use App\Models\Label;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ArtistFile>
 */
class ArtistFileFactory extends Factory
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
            'artist_id' => Artist::factory(),
            'kind' => ArtistFileKind::Photo,
            'disk' => 'local',
            'path' => 'artists/example/'.fake()->uuid().'.jpg',
            'original_name' => 'example-photo.jpg',
            'mime_type' => 'image/jpeg',
            'size' => 1024,
        ];
    }

    /**
     * A file a website may show.
     */
    public function public(): static
    {
        return $this->state(['is_public' => true]);
    }
}
