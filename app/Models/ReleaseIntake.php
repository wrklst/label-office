<?php

namespace App\Models;

use App\Enums\ArtistRole;
use App\Enums\LabelRole;
use App\Models\Concerns\BelongsToLabel;
use App\Notifications\ReleaseIntakeDelivered;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * What a label asks one payee to deliver for a release before the
 * agreement is drafted: the tracklist, the details of the release and of
 * each track, the masters, the cover and where the payee is paid. Each is
 * an item the payee hands in under My releases and the label accepts or
 * hands back; nothing reaches the release before it is accepted. Once
 * everything is accepted the agreement is drafted from the release.
 *
 * @property int $id
 * @property int $label_id
 * @property int $release_id
 * @property int $payee_id
 * @property string $status One of the constants below.
 * @property string|null $note What the label tells the payee.
 * @property list<string> $asked The kinds of item asked for.
 * @property CarbonImmutable|null $opened_at
 * @property CarbonImmutable|null $completed_at
 * @property int|null $agreement_id The agreement drafted from it.
 * @property-read Release $release
 * @property-read Payee $payee
 * @property-read Collection<int, ReleaseIntakeItem> $items
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['label_id', 'release_id', 'payee_id', 'status', 'note', 'asked', 'opened_at', 'completed_at', 'agreement_id'])]
class ReleaseIntake extends Model
{
    use BelongsToLabel;

    public const string OPEN = 'open';

    public const string COMPLETE = 'complete';

    public const string CLOSED = 'closed';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'asked' => 'array',
            'opened_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Release, $this>
     */
    public function release(): BelongsTo
    {
        return $this->belongsTo(Release::class)->withoutGlobalScope('label');
    }

    /**
     * @return BelongsTo<Payee, $this>
     */
    public function payee(): BelongsTo
    {
        return $this->belongsTo(Payee::class)->withoutGlobalScope('label');
    }

    /**
     * @return HasMany<ReleaseIntakeItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(ReleaseIntakeItem::class);
    }

    /**
     * The intakes a user delivers for, in whichever label: those of the
     * payees the user's own memberships are linked to, not closed.
     *
     * @param  Builder<ReleaseIntake>  $query
     */
    public function scopeForPayeeUser(Builder $query, User $user): void
    {
        $query->withoutGlobalScope('label')
            ->where('status', '!=', self::CLOSED)
            ->whereExists(fn ($member) => $member->from('label_user')
                ->whereColumn('label_user.label_id', 'release_intakes.label_id')
                ->whereColumn('label_user.payee_id', 'release_intakes.payee_id')
                ->where('label_user.user_id', $user->id));
    }

    /**
     * Everyone whose account is linked to the payee: who is told and who
     * delivers.
     *
     * @return Collection<int, User>
     */
    public function people(): Collection
    {
        return User::query()->whereIn('id', DB::table('label_user')->where('label_id', $this->label_id)->where('payee_id', $this->payee_id)->select('user_id'))->get();
    }

    /**
     * Open what was asked for. The metadata sheet and the master of each
     * track wait for the tracklist when it was asked for: the tracks are
     * made from it.
     */
    public function openItems(): void
    {
        foreach ([ReleaseIntakeItem::TRACKLIST, ReleaseIntakeItem::RELEASE_FIELDS] as $kind) {
            if (in_array($kind, $this->asked, true)) {
                $this->items()->create(['kind' => $kind, 'title' => ReleaseIntakeItem::TITLES[$kind]]);
            }
        }

        if (! in_array(ReleaseIntakeItem::TRACKLIST, $this->asked, true)) {
            $this->openTrackItems();
        }

        foreach ([ReleaseIntakeItem::COVER, ReleaseIntakeItem::ARTWORK, ReleaseIntakeItem::PAYEE_DETAILS] as $kind) {
            if (in_array($kind, $this->asked, true)) {
                $this->items()->create(['kind' => $kind, 'title' => ReleaseIntakeItem::TITLES[$kind]]);
            }
        }

        $this->noteDetails();
    }

    /**
     * The metadata sheet and the master of each track of the release, as
     * far as they were asked for and are not open already.
     */
    public function openTrackItems(): void
    {
        foreach ($this->release->tracks()->withoutGlobalScope('label')->get() as $track) {
            foreach ([ReleaseIntakeItem::TRACK_SHEET, ReleaseIntakeItem::MASTER] as $kind) {
                if (in_array($kind, $this->asked, true) && $this->items()->where('kind', $kind)->where('track_id', $track->id)->doesntExist()) {
                    $this->items()->create(['kind' => $kind, 'track_id' => $track->id, 'title' => ReleaseIntakeItem::TITLES[$kind].': '.$track->title()]);
                }
            }
        }
    }

    /**
     * The payee's details count as delivered once they confirmed them with
     * an address, a country and where they are paid.
     */
    public function noteDetails(): void
    {
        $payee = $this->payee()->first();

        if ($payee === null || $payee->details_confirmed_at === null || in_array(null, [$payee->address, $payee->country, $payee->payment_details], true)) {
            return;
        }

        $this->items()->where('kind', ReleaseIntakeItem::PAYEE_DETAILS)->whereIn('status', [ReleaseIntakeItem::OPEN, ReleaseIntakeItem::RETURNED])->get()
            ->each(fn (ReleaseIntakeItem $item) => $item->markDelivered());
    }

    /**
     * Complete once everything is accepted, open again when something is
     * handed back.
     */
    public function refreshStatus(): void
    {
        if ($this->status === self::CLOSED) {
            return;
        }

        $done = $this->items()->where('status', '!=', ReleaseIntakeItem::ACCEPTED)->doesntExist();

        $this->update($done
            ? ['status' => self::COMPLETE, 'completed_at' => $this->completed_at ?? now()]
            : ['status' => self::OPEN, 'completed_at' => null]);
    }

    /**
     * Tell the label's admins once the payee has delivered everything:
     * when what was just handed in was the last thing waiting.
     */
    public function tellLabelIfAllDelivered(bool $wasWaiting): void
    {
        if (! $wasWaiting || ! $this->isAllDelivered()) {
            return;
        }

        $admins = Label::query()->find($this->label_id)?->users()->wherePivot('role', LabelRole::Admin->value)->get() ?? [];

        Notification::send($admins, new ReleaseIntakeDelivered($this, $this->payee->name, $this->release->name));
    }

    /**
     * The items as both sides see them, in the order the payee works
     * through them: the tracklist and the release first, each track's
     * sheet and master in the order they were opened, then the cover,
     * the artwork and the payee's details.
     *
     * @param  Collection<int, ReleaseIntakeItem>  $items
     * @return list<array<string, mixed>>
     */
    public function itemRows(Collection $items): array
    {
        $kinds = array_keys(ReleaseIntakeItem::TITLES);

        return array_values($items->sortBy([
            fn (ReleaseIntakeItem $a, ReleaseIntakeItem $b): int => array_search($a->kind, $kinds, true) <=> array_search($b->kind, $kinds, true),
            fn (ReleaseIntakeItem $a, ReleaseIntakeItem $b): int => $a->id <=> $b->id,
        ])->map(fn (ReleaseIntakeItem $item): array => $item->toRow())->all());
    }

    /**
     * The tracklist the release has now: what the payee starts from, and
     * what the label compares what they sent with.
     *
     * @return list<array{track_id: int, name: string, version: string|null, isrc: string|null, featuring: string}>
     */
    public function currentTracklist(): array
    {
        return array_values($this->release->tracks()->withoutGlobalScope('label')->with(['artists' => fn ($artists) => $artists->withoutGlobalScope('label')])->get()
            ->map(fn (Track $track): array => [
                'track_id' => $track->id,
                'name' => $track->name,
                'version' => $track->version,
                'isrc' => $track->isrc,
                'featuring' => $track->artists->filter(fn (Artist $artist): bool => $artist->pivot->getAttribute('role') === ArtistRole::Featuring->value)->pluck('name')->implode(', '),
            ])->all());
    }

    /**
     * What the release has now in the fields the payee is asked about.
     *
     * @return array<string, mixed>
     */
    public function currentFields(): array
    {
        return [
            ...$this->release->only(ReleaseIntakeItem::RELEASE_FIELD_NAMES),
            'artists' => array_values($this->release->artists()->withoutGlobalScope('label')->get()
                ->map(fn (Artist $artist): array => ['name' => $artist->name, 'role' => (string) $artist->pivot->getAttribute('role')])->all()),
        ];
    }

    /**
     * Whether nothing is waiting for the payee any more.
     */
    public function isAllDelivered(): bool
    {
        return $this->items()->whereIn('status', [ReleaseIntakeItem::OPEN, ReleaseIntakeItem::RETURNED])->doesntExist();
    }
}
