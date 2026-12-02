<?php

namespace App\Models;

use App\Enums\AirplaySiteCategory;
use App\Models\Concerns\BelongsToLabel;
use Carbon\CarbonImmutable;
use Database\Factories\AirplaySiteFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * One entry of the label's site register: what kind of site a domain
 * is, and whether the AI service or a person said so.
 *
 * @property int $id
 * @property int $label_id
 * @property string $domain
 * @property AirplaySiteCategory $category
 * @property string $decided_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['label_id', 'domain', 'category', 'decided_by'])]
class AirplaySite extends Model
{
    /** @use HasFactory<AirplaySiteFactory> */
    use BelongsToLabel, HasFactory;

    public const string BY_AI = 'ai';

    public const string BY_USER = 'user';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['category' => AirplaySiteCategory::class];
    }
}
