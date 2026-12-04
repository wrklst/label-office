<?php

namespace App\Http\Resources\Website;

use App\Models\Track;
use App\Services\Releases\ArtistCredits;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A track on a release as a website lists it.
 *
 * @mixin Track
 */
class TrackResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'disc' => $this->disc_number,
            'number' => $this->track_number,
            'name' => $this->name,
            'version' => $this->version,
            'artist' => ArtistCredits::display($this->resource),
            'artists' => ReleaseResource::credits($this->resource),
            'isrc' => $this->isrc,
            'duration' => $this->duration,
            'explicit' => $this->explicit,
            'links' => ReleaseResource::links($this->platformLinks),
        ];
    }
}
