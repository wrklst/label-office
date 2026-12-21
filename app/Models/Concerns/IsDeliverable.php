<?php

namespace App\Models\Concerns;

/**
 * Something a payee owes the label, and where it stands: open, delivered,
 * handed back with a note, or accepted. Shared by the deliverables of an
 * agreement and the items of a release intake.
 */
trait IsDeliverable
{
    public const string OPEN = 'open';

    public const string DELIVERED = 'delivered';

    public const string RETURNED = 'returned';

    public const string ACCEPTED = 'accepted';

    /**
     * The payee handed it in: what they sent is in the attributes.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function markDelivered(array $attributes = []): void
    {
        $this->update(['status' => self::DELIVERED, 'delivered_at' => now(), 'returned_note' => null, ...$attributes]);
    }

    public function markAccepted(): void
    {
        $this->update(['status' => self::ACCEPTED, 'accepted_at' => now(), 'returned_note' => null]);
    }

    public function handBack(string $note): void
    {
        $this->update(['status' => self::RETURNED, 'accepted_at' => null, 'returned_note' => $note]);
    }

    public function isAccepted(): bool
    {
        return $this->status === self::ACCEPTED;
    }

    /**
     * Accepted or marked as received: anything not accepted yet.
     */
    public function canBeAccepted(): bool
    {
        return in_array($this->status, [self::OPEN, self::DELIVERED, self::RETURNED], true);
    }

    /**
     * Only what was delivered can be handed back.
     */
    public function canBeHandedBack(): bool
    {
        return in_array($this->status, [self::DELIVERED, self::ACCEPTED], true);
    }
}
