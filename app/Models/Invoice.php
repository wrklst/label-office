<?php

namespace App\Models;

use App\Models\Concerns\BelongsToLabel;
use Carbon\CarbonImmutable;
use Database\Factories\InvoiceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * The label's invoice for statements a distributor pays only against one.
 *
 * @property int $id
 * @property int $label_id
 * @property string|null $lexware_id The invoice in Lexware Office; null for one recorded by hand.
 * @property string|null $lexware_contact_id Who it is addressed to in Lexware, offered again for the next draft.
 * @property string|null $number Null while it is a draft in Lexware.
 * @property CarbonImmutable|null $issued_on
 * @property string|null $recipient
 * @property numeric-string $net_total
 * @property string $status One of STATUSES.
 * @property CarbonImmutable|null $paid_on
 * @property array<string, mixed>|null $payload The body sent to Lexware for a draft.
 * @property string|null $error Why creating the draft may have failed, for the user.
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['label_id', 'lexware_id', 'lexware_contact_id', 'number', 'issued_on', 'recipient', 'net_total', 'status', 'paid_on', 'payload', 'error'])]
class Invoice extends Model
{
    /** @use HasFactory<InvoiceFactory> */
    use BelongsToLabel, HasFactory;

    /**
     * pending while the draft request runs, failed when Lexware may still
     * have created it; the others are Lexware's own. An invoice recorded
     * by hand is open or paid. Only a voided one bills nothing.
     */
    public const array STATUSES = ['pending', 'failed', 'draft', 'open', 'paid', 'voided'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'issued_on' => 'date:Y-m-d',
            'paid_on' => 'date:Y-m-d',
            'net_total' => 'decimal:2',
            'payload' => 'array',
        ];
    }

    /**
     * The statements it bills, each with the part of it billed here.
     *
     * @return BelongsToMany<DataImport, $this, Pivot, 'pivot'>
     */
    public function statements(): BelongsToMany
    {
        return $this->belongsToMany(DataImport::class)->withPivot('amount');
    }

    /**
     * The invoice in the Lexware web app: the editor while it is a draft, the invoice itself after.
     */
    public function lexwareUrl(): ?string
    {
        return $this->lexware_id === null ? null : "https://app.lexware.de/permalink/invoices/edit/{$this->lexware_id}";
    }
}
