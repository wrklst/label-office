<?php

namespace App\Http\Resources\Website;

use App\Http\Controllers\ArtistImageController;
use App\Models\Artist;
use App\Models\ArtistFile;
use App\Services\Releases\ReleaseImageSize;
use App\Services\Website\ArtistProfile;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\URL;

/**
 * An artist as a website shows them. A list names each artist; one
 * artist comes with their profile, their public releases and the files
 * the label marked for the website. What the profile holds is decided
 * by ArtistProfile; this adds the addresses of the pictures and files.
 *
 * @mixin Artist
 */
class ArtistResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'on_roster' => $this->on_roster,
            'alias_of' => $this->alias_of_id,
            'spotify_id' => $this->spotify_id,
            'image' => ArtistImageController::stored($this->resource) === null ? null
                : URL::signedRoute('api.website.artist-image', ['artist' => $this->id, 'v' => substr(md5((string) $this->image_path), 0, 8)]),
            ...(! $this->resource->relationLoaded('publicReleases') ? [] : [
                'bio' => $this->bio,
                'links' => ArtistProfile::links($this->resource),
                'booking' => ['contact' => $this->booking_contact, 'email' => $this->booking_email],
                'promo_email' => $this->promo_email,
                'files' => ArtistProfile::files($this->resource)->map(self::file(...))->all(),
                'releases' => ReleaseResource::collection($this->resource->getRelation('publicReleases')),
            ]),
        ];
    }

    /**
     * A file the label marked for the website, with the address it is
     * fetched at and, for a picture, the addresses of its smaller copies.
     *
     * @return array{id: int, kind: string, name: string, mime_type: string|null, size: int, url: string, images: array<string, string>|null}
     */
    private static function file(ArtistFile $file): array
    {
        return [
            'id' => $file->id,
            'kind' => $file->kind->value,
            'name' => $file->original_name,
            'mime_type' => $file->mime_type,
            'size' => $file->size,
            'url' => URL::signedRoute('api.website.artist-file', ['artist_file' => $file->id]),
            'images' => ! $file->isImage() ? null : collect(ReleaseImageSize::cases())->mapWithKeys(fn (ReleaseImageSize $size): array => [
                $size->value => URL::signedRoute('api.website.artist-file-image', ['artist_file' => $file->id, 'size' => $size->value]),
            ])->all(),
        ];
    }
}
