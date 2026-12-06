<?php

namespace App\Models;

use App\Services\Catalog\MetadataSheet;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * One thing the payee owes under an agreement: a line of what the
 * agreement says is to be delivered, with the file handed in for it.
 * The file is an ordinary file of the agreement's release. A metadata
 * sheet is a deliverable too, one that is a form and not a file: see
 * MetadataSheet.
 *
 * @property int $id
 * @property int $agreement_id
 * @property string $title
 * @property string $kind A file, or the metadata sheet: one of the two constants below.
 * @property string $status One of the constants below.
 * @property int|null $release_file_id
 * @property string|null $sheet The metadata sheet as the payee confirmed it, as the text its hash was taken of.
 * @property string|null $sheet_hash The SHA-256 of that text.
 * @property-read Agreement $agreement
 * @property string|null $returned_note Why the label asked for it again.
 * @property CarbonImmutable|null $delivered_at
 * @property CarbonImmutable|null $accepted_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['agreement_id', 'title', 'kind', 'status', 'release_file_id', 'sheet', 'sheet_hash', 'returned_note', 'delivered_at', 'accepted_at'])]
class AgreementDeliverable extends Model
{
    public const string FILE = 'file';

    public const string METADATA = 'metadata';

    public const string OPEN = 'open';

    public const string DELIVERED = 'delivered';

    public const string RETURNED = 'returned';

    public const string ACCEPTED = 'accepted';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'delivered_at' => 'immutable_datetime',
            'accepted_at' => 'immutable_datetime',
        ];
    }

    /**
     * What a line of the agreement asks for: the metadata sheet when it
     * names the metadata, a file otherwise.
     */
    public static function kindOf(string $title): string
    {
        return Str::contains($title, 'metadata', ignoreCase: true) ? self::METADATA : self::FILE;
    }

    /**
     * @return BelongsTo<Agreement, $this>
     */
    public function agreement(): BelongsTo
    {
        return $this->belongsTo(Agreement::class);
    }

    /**
     * The file handed in, in whichever label the reader works.
     *
     * @return BelongsTo<ReleaseFile, $this>
     */
    public function file(): BelongsTo
    {
        return $this->belongsTo(ReleaseFile::class, 'release_file_id')->withoutGlobalScope('label');
    }

    /**
     * What the label and the payee both see of it.
     *
     * @return array{id: int, title: string, kind: string, status: string, file: string|null, file_id: int|null, sheet: array{agreement: string, confirmed_by: string, confirmed_at: string, tracks: list<array<string, mixed>>}|null, sheet_hash: string|null, returned_note: string|null, delivered_at: string|null, accepted_at: string|null}
     */
    public function toRow(): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'kind' => $this->kind,
            'status' => $this->status,
            'file' => $this->file?->original_name,
            'file_id' => $this->release_file_id,
            'sheet' => MetadataSheet::read($this),
            'sheet_hash' => $this->sheet_hash,
            'returned_note' => $this->returned_note,
            'delivered_at' => $this->delivered_at?->toIso8601String(),
            'accepted_at' => $this->accepted_at?->toIso8601String(),
        ];
    }
}
