<?php

namespace App\Models;

use App\Enums\ArtistRole;
use App\Enums\ReleaseFileKind;
use App\Models\Concerns\IsDeliverable;
use App\Services\Catalog\MetadataSheet;
use App\Services\Catalog\SheetSubject;
use App\Services\Imports\Identifiers;
use App\Services\Releases\ArtistCredits;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

/**
 * One thing a release intake asks of the payee. The tracklist, the
 * details of the release and the metadata sheet of a track are forms the
 * payee confirms; the master of a track, the cover and further artwork
 * are files; the payee's own details are confirmed under My details.
 * What the payee sends is kept here, and reaches the release only when
 * the label accepts it.
 *
 * @property int $id
 * @property int $release_intake_id
 * @property string $kind One of the kinds below.
 * @property int|null $track_id The track a metadata sheet or a master is for.
 * @property string $title
 * @property string $status One of the constants of IsDeliverable.
 * @property string|null $payload What the payee confirmed, as the text its hash was taken of.
 * @property string|null $payload_hash The SHA-256 of that text.
 * @property int|null $release_file_id
 * @property string|null $returned_note
 * @property CarbonImmutable|null $delivered_at
 * @property CarbonImmutable|null $accepted_at
 * @property-read ReleaseIntake $intake
 * @property-read Track|null $track
 * @property-read ReleaseFile|null $file
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['release_intake_id', 'kind', 'track_id', 'title', 'status', 'payload', 'payload_hash', 'release_file_id', 'returned_note', 'delivered_at', 'accepted_at'])]
class ReleaseIntakeItem extends Model implements SheetSubject
{
    use IsDeliverable;

    public const string TRACKLIST = 'tracklist';

    public const string RELEASE_FIELDS = 'release_fields';

    public const string TRACK_SHEET = 'track_sheet';

    public const string MASTER = 'master';

    public const string COVER = 'cover';

    public const string ARTWORK = 'artwork';

    public const string PAYEE_DETAILS = 'payee_details';

    /** Every kind, in the order the payee is asked for them. */
    public const array TITLES = [
        self::TRACKLIST => 'Tracklist',
        self::RELEASE_FIELDS => 'Release details',
        self::TRACK_SHEET => 'Metadata sheet',
        self::MASTER => 'Master',
        self::COVER => 'Cover',
        self::ARTWORK => 'Further artwork',
        self::PAYEE_DETAILS => 'Contact and payment details',
    ];

    /** Filled in and confirmed by the payee: accepted only once they did. */
    public const array FORMS = [self::TRACKLIST, self::RELEASE_FIELDS, self::TRACK_SHEET];

    /** Handed in as a file. */
    public const array FILES = [self::MASTER, self::COVER, self::ARTWORK];

    /** What the payee may say about the release, named as the release form names it. */
    public const array RELEASE_FIELD_NAMES = ['genre', 'subgenre', 'language', 'p_line', 'c_line', 'explicit', 'ai_artwork'];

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
     * @return BelongsTo<ReleaseIntake, $this>
     */
    public function intake(): BelongsTo
    {
        return $this->belongsTo(ReleaseIntake::class, 'release_intake_id')->withoutGlobalScope('label');
    }

    /**
     * @return BelongsTo<Track, $this>
     */
    public function track(): BelongsTo
    {
        return $this->belongsTo(Track::class)->withoutGlobalScope('label');
    }

    /**
     * @return BelongsTo<ReleaseFile, $this>
     */
    public function file(): BelongsTo
    {
        return $this->belongsTo(ReleaseFile::class, 'release_file_id')->withoutGlobalScope('label');
    }

    /**
     * The track of a metadata sheet, while it is still on the release.
     *
     * @return Collection<int, Track>
     */
    public function sheetTracks(): Collection
    {
        return Track::query()->withoutGlobalScope('label')->onRelease($this->intake->release_id)->whereKey((int) $this->track_id)->get();
    }

    public function sheetName(): string
    {
        return $this->intake->release->name;
    }

    /**
     * What the payee confirmed for the tracklist or the release.
     *
     * @return array<string, mixed>|null
     */
    public function data(): ?array
    {
        $data = in_array($this->kind, [self::TRACKLIST, self::RELEASE_FIELDS], true) && $this->payload !== null ? json_decode($this->payload, true) : null;

        return is_array($data) ? $data : null;
    }

    /**
     * Keep what the payee confirmed, as the text its hash is taken of.
     *
     * @param  array<string, mixed>  $data
     */
    public function keep(array $data, User $user): void
    {
        $text = (string) json_encode([...$data, 'confirmed_by' => $user->name, 'confirmed_at' => now()->toIso8601String()], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        $this->markDelivered(['payload' => $text, 'payload_hash' => hash('sha256', $text)]);
    }

    /**
     * The label takes it: what it says is written to the release.
     */
    public function accept(): void
    {
        DB::transaction(function (): void {
            $release = $this->intake->release;

            match ($this->kind) {
                self::TRACKLIST => $this->applyTracklist($release),
                self::RELEASE_FIELDS => $this->applyReleaseFields($release),
                self::TRACK_SHEET => MetadataSheet::apply($this),
                self::MASTER => $this->file?->update(['kind' => ReleaseFileKind::Audio, 'track_id' => $this->track_id]),
                self::COVER => $this->file?->makeCover(),
                default => null,
            };

            $this->markAccepted();
            $this->intake->refreshStatus();
        });
    }

    /**
     * What the label and the payee both see of it.
     *
     * @return array<string, mixed>
     */
    public function toRow(): array
    {
        return [
            'id' => $this->id,
            'step' => $this->kind,
            // How the shared list words its status: a file is delivered, a form confirmed.
            'kind' => in_array($this->kind, self::FILES, true) ? 'file' : 'metadata',
            'track_id' => $this->track_id,
            'title' => $this->title,
            'status' => $this->status,
            'file' => $this->file?->original_name,
            'file_id' => $this->release_file_id,
            'sheet' => $this->kind === self::TRACK_SHEET ? MetadataSheet::read($this) : null,
            'sheet_hash' => $this->kind === self::TRACK_SHEET ? $this->payload_hash : null,
            'data' => $this->data(),
            'returned_note' => $this->returned_note,
            'delivered_at' => $this->delivered_at?->toIso8601String(),
            'accepted_at' => $this->accepted_at?->toIso8601String(),
        ];
    }

    /**
     * The tracks of the release in the order of the list: a row that names
     * a track changes it, a row with the ISRC of a track the label has puts
     * that track on the release, any other row is a new track. A track the
     * list leaves out stays where it is: taking it off would delete it.
     */
    private function applyTracklist(Release $release): void
    {
        foreach (array_values($this->data()['tracks'] ?? []) as $position => $row) {
            $isrc = Identifiers::isrc($row['isrc'] ?? null);
            $track = isset($row['track_id']) ? Track::query()->withoutGlobalScope('label')->onRelease($release->id)->whereKey((int) $row['track_id'])->first() : null;
            $same = $isrc === null ? null : Track::query()->withoutGlobalScope('label')->where('label_id', $release->label_id)->where('isrc', $isrc)->when($track, fn ($query) => $query->whereKeyNot($track->id))->first();

            abort_if($track !== null && $same !== null, 409, "Another track already has the ISRC {$isrc}: {$same?->name}. Hand the tracklist back, or change that track first.");

            $attributes = ['name' => $row['name'], 'version' => $row['version'] ?? null, ...($isrc === null ? [] : ['isrc' => $isrc])];

            if ($track !== null) {
                $track->update($attributes);
            } elseif ($same !== null) {
                $track = $same;
                $track->addAlias($row['name']);
            } else {
                $track = Track::query()->create([...$attributes, 'label_id' => $release->label_id, 'release_id' => $release->id, 'artist_id' => $release->artist_id]);
            }

            $track->putOn($release->id, $position + 1);

            // The featured artists are the ones the payee named; the other credits of the track stay.
            $kept = $track->artists()->withoutGlobalScope('label')->wherePivot('role', '!=', ArtistRole::Featuring->value)->get()
                ->map(fn (Artist $artist): array => ['artist_id' => $artist->id, 'role' => (string) $artist->pivot->getAttribute('role')])->all();
            ArtistCredits::sync($track, [...$kept, ...array_map(
                fn (string $name): array => ['artist_id' => $this->artistNamed($name, $release->label_id), 'role' => ArtistRole::Featuring->value],
                array_values(array_filter(array_map(trim(...), explode(',', (string) ($row['featuring'] ?? ''))))),
            )]);
        }

        $this->intake->openTrackItems();
    }

    private function applyReleaseFields(Release $release): void
    {
        $data = $this->data() ?? [];

        $release->update(array_intersect_key($data, array_flip(self::RELEASE_FIELD_NAMES)));

        ArtistCredits::sync($release, array_map(
            fn (array $credit): array => ['artist_id' => $this->artistNamed((string) $credit['name'], $release->label_id), 'role' => (string) $credit['role']],
            array_values(array_filter($data['artists'] ?? [], is_array(...))),
        ));
    }

    /**
     * The label's artist of this name, made when there is none.
     */
    private function artistNamed(string $name, int $labelId): int
    {
        $name = trim($name);
        $key = Identifiers::nameKey($name);

        $artist = Artist::query()->withoutGlobalScope('label')->where('label_id', $labelId)->whereRaw('lower(name) = ?', [mb_strtolower($name)])->get()
            ->first(fn (Artist $artist): bool => Identifiers::nameKey($artist->name) === $key);

        return $artist->id ?? Artist::query()->create(['label_id' => $labelId, 'name' => $name])->id;
    }
}
