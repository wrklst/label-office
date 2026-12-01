<?php

namespace App\Models;

use App\Models\Concerns\BelongsToLabel;
use Carbon\CarbonImmutable;
use Database\Factories\StatementFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

/**
 * @property int $id
 * @property int $label_id
 * @property int $payee_id
 * @property int $period_id
 * @property int|null $revision_of_id
 * @property string $name
 * @property bool $archived
 * @property CarbonImmutable|null $published_at
 * @property numeric-string $balance
 * @property numeric-string $payable
 * @property array<string, mixed> $data
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['label_id', 'payee_id', 'period_id', 'revision_of_id', 'name', 'archived', 'published_at', 'balance', 'payable', 'data'])]
class Statement extends Model
{
    /** @use HasFactory<StatementFactory> */
    use BelongsToLabel, HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'archived' => 'boolean',
            'published_at' => 'datetime',
            'data' => 'array',
            'balance' => 'decimal:15',
            'payable' => 'decimal:15',
        ];
    }

    /**
     * Show the statement to its payee. They see one statement per period,
     * so publishing a revision retires the ones before it.
     */
    public function publish(): void
    {
        DB::transaction(function (): void {
            $this->update(['published_at' => now()]);

            self::query()
                ->where('period_id', $this->period_id)
                ->where('payee_id', $this->payee_id)
                ->whereKeyNot($this->id)
                ->where('archived', false)
                ->update(['archived' => true]);
        });
    }

    /**
     * @return BelongsTo<Payee, $this>
     */
    public function payee(): BelongsTo
    {
        return $this->belongsTo(Payee::class);
    }

    /**
     * @return BelongsTo<Period, $this>
     */
    public function period(): BelongsTo
    {
        return $this->belongsTo(Period::class);
    }

    /**
     * @return BelongsTo<Statement, $this>
     */
    public function revisionOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'revision_of_id');
    }
}
