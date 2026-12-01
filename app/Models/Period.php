<?php

namespace App\Models;

use App\Models\Concerns\BelongsToLabel;
use Carbon\CarbonImmutable;
use Database\Factories\PeriodFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $label_id
 * @property string $name
 * @property CarbonImmutable $starts_on
 * @property CarbonImmutable $ends_on
 * @property CarbonImmutable|null $closed_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['label_id', 'name', 'starts_on', 'ends_on', 'closed_at'])]
class Period extends Model
{
    /** @use HasFactory<PeriodFactory> */
    use BelongsToLabel, HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'starts_on' => 'date:Y-m-d',
            'ends_on' => 'date:Y-m-d',
            'closed_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<Statement, $this>
     */
    public function statements(): HasMany
    {
        return $this->hasMany(Statement::class);
    }

    /**
     * @return HasMany<Payout, $this>
     */
    public function payouts(): HasMany
    {
        return $this->hasMany(Payout::class);
    }

    /**
     * Periods that have ended and none of whose current statements has
     * been published yet. One still running is left out: its figures are
     * not complete, and so is one closed because it had nothing to state.
     *
     * @param  Builder<Period>  $query
     */
    public function scopeAwaitingPublication(Builder $query): void
    {
        $query->where('ends_on', '<', today()->toDateString())->whereNull('closed_at')->whereDoesntHave('statements', fn (Builder $query) => $query->where('archived', false)->whereNotNull('published_at'));
    }

    /**
     * Why the period cannot be deleted, or null when it can.
     */
    public function deleteBlock(): ?string
    {
        return $this->payouts()->exists() || $this->statements()->where('archived', false)->whereNotNull('published_at')->exists()
            ? 'This period has payouts or published statements and cannot be deleted.'
            : null;
    }
}
