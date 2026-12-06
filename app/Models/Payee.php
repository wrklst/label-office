<?php

namespace App\Models;

use App\Models\Concerns\BelongsToLabel;
use Carbon\CarbonImmutable;
use Database\Factories\PayeeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $label_id
 * @property string $name
 * @property string|null $email
 * @property list<string>|null $tags
 * @property string|null $notes
 * @property string|null $legal_name The name the payee signs agreements under, when it is not the name above.
 * @property string|null $address
 * @property string|null $country Where the payee is resident for tax, as an ISO code.
 * @property string|null $vat_id
 * @property string|null $payment_details Where the payee is paid: bank account, PayPal or the like. Encrypted.
 * @property string|null $previous_payment_details What was there before the payee changed it, until the label has checked the change. Encrypted.
 * @property CarbonImmutable|null $payment_details_changed_at When the payee changed where they are paid; null once the label has checked it.
 * @property CarbonImmutable|null $details_confirmed_at When the payee last confirmed their own details.
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['label_id', 'name', 'email', 'tags', 'notes', 'legal_name', 'address', 'country', 'vat_id', 'payment_details', 'previous_payment_details', 'payment_details_changed_at', 'details_confirmed_at'])]
#[Hidden(['payment_details', 'previous_payment_details'])]
class Payee extends Model
{
    /** @use HasFactory<PayeeFactory> */
    use BelongsToLabel, HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tags' => 'array',
            'payment_details' => 'encrypted',
            'previous_payment_details' => 'encrypted',
            'payment_details_changed_at' => 'immutable_datetime',
            'details_confirmed_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return HasMany<ContractSplit, $this>
     */
    public function splits(): HasMany
    {
        return $this->hasMany(ContractSplit::class);
    }

    /**
     * @return HasMany<Payout, $this>
     */
    public function payouts(): HasMany
    {
        return $this->hasMany(Payout::class);
    }

    /**
     * @return HasMany<Statement, $this>
     */
    public function statements(): HasMany
    {
        return $this->hasMany(Statement::class);
    }

    /**
     * Only the payees who changed where they are paid and whose change
     * the label has not checked yet.
     *
     * @param  Builder<Payee>  $query
     */
    public function scopePaymentDetailsChanged(Builder $query): void
    {
        $query->whereNotNull('payees.payment_details_changed_at');
    }

    /**
     * What a page may say about the payment details without showing them.
     *
     * @return array{has_payment_details: bool, payment_details_changed_on: string|null, details_confirmed_on: string|null}
     */
    public function detailsState(): array
    {
        return [
            'has_payment_details' => $this->payment_details !== null,
            'payment_details_changed_on' => $this->payment_details_changed_at?->toDateString(),
            'details_confirmed_on' => $this->details_confirmed_at?->toDateString(),
        ];
    }

    /**
     * The payee confirms their own details. A change of where they are
     * paid is held for the label to check, with what was there before:
     * whoever got into the payee's mailbox or account would change it the
     * same way. A first entry has nothing to be held against, and going
     * back to what was there takes the change away.
     *
     * @param  array{legal_name?: string|null, address?: string|null, country?: string|null, vat_id?: string|null, payment_details?: string|null}  $details
     */
    public function confirmDetails(array $details): void
    {
        $before = $this->previous_payment_details ?? $this->payment_details;
        $now = array_key_exists('payment_details', $details) ? $details['payment_details'] : $this->payment_details;
        $changed = $before !== null && $now !== $before;

        $this->update([
            ...$details,
            'previous_payment_details' => $changed ? $before : null,
            'payment_details_changed_at' => $changed ? ($now === $this->payment_details ? $this->payment_details_changed_at : now()) : null,
            'details_confirmed_at' => now(),
        ]);
    }

    /**
     * The label has asked the payee about a change of where they are
     * paid: the new details stay, or the ones from before come back.
     */
    public function settlePaymentDetails(bool $restore): void
    {
        $this->update([
            'payment_details' => $restore ? $this->previous_payment_details : $this->payment_details,
            'previous_payment_details' => null,
            'payment_details_changed_at' => null,
        ]);
    }

    /**
     * Why the payee cannot be deleted, or null when it can.
     */
    public function deleteBlock(): ?string
    {
        $hasTransfers = Transaction::query()->where('payee_id', $this->id)->exists();

        if ($hasTransfers || $this->payouts()->exists() || $this->statements()->exists()) {
            return 'This payee has transfers, payouts or statements and cannot be deleted.';
        }

        return Agreement::query()->where(fn ($query) => $query->where('payee_id', $this->id)->orWhere('artist_payee_id', $this->id))->exists()
            ? 'This payee is a party to an agreement and cannot be deleted. Delete the agreement first.'
            : null;
    }
}
