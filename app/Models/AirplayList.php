<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\AirplayListFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * One list of unmatched plays or works a collecting society publishes,
 * as its page links it now. A file is read once for all labels; what it
 * says about a track becomes a finding of that track's label.
 *
 * @property int $id
 * @property string $society
 * @property string $title
 * @property string $url
 * @property string $url_hash
 * @property int|null $rows_count
 * @property CarbonImmutable|null $read_at
 * @property string|null $catalog_hash What was looked for when it was read: a file that has not changed is read again only for a changed catalog.
 * @property string|null $error Why the last attempt to read it failed.
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['society', 'title', 'url', 'url_hash', 'rows_count', 'read_at', 'catalog_hash', 'error'])]
class AirplayList extends Model
{
    /** @use HasFactory<AirplayListFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['read_at' => 'immutable_datetime'];
    }
}
