<?php

namespace App\Http\Controllers;

use App\Models\Release;
use App\Models\ReleaseIntake;
use App\Models\ReleaseIntakeItem;
use App\Notifications\ReleaseIntakeItemReturned;
use App\Notifications\ReleaseIntakeOpened;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * The label's side of a release intake: ask a payee for what the
 * release needs, then accept each item or hand it back with a note.
 */
class ReleaseIntakeController extends Controller
{
    /**
     * The intakes of a release for its Intake tab, not closed, with what
     * the release has now to compare what was sent with.
     *
     * @return array{list: list<array<string, mixed>>, now: array{tracks: list<array<string, mixed>>, fields: array<string, mixed>}|null, kinds: list<array{value: string, label: string}>}
     */
    public static function props(Release $release): array
    {
        $intakes = ReleaseIntake::query()->where('release_id', $release->id)->where('status', '!=', ReleaseIntake::CLOSED)
            ->with(['payee:id,name', 'items.file', 'items.track'])->latest('id')->get();
        $first = $intakes->first();

        return [
            'list' => array_values($intakes->map(fn (ReleaseIntake $intake): array => [
                ...$intake->only(['id', 'status', 'note', 'payee_id', 'agreement_id']),
                'payee' => $intake->payee->name,
                'opened_at' => $intake->opened_at?->toIso8601String(),
                'completed_at' => $intake->completed_at?->toIso8601String(),
                'unlinked' => $intake->people()->isEmpty(),
                'items' => $intake->itemRows($intake->items),
            ])->all()),
            'now' => $first === null ? null : ['tracks' => $first->currentTracklist(), 'fields' => $first->currentFields()],
            'kinds' => array_map(fn (string $kind, string $title): array => ['value' => $kind, 'label' => $title], array_keys(ReleaseIntakeItem::TITLES), ReleaseIntakeItem::TITLES),
        ];
    }

    public function store(Request $request, Release $release): RedirectResponse
    {
        $input = $request->validate([
            'payee_id' => ['required', 'integer', Rule::exists('payees', 'id')->where('label_id', $release->label_id)],
            'note' => ['nullable', 'string', 'max:5000'],
            'asked' => ['required', 'array', 'min:1'],
            'asked.*' => ['string', Rule::in(array_keys(ReleaseIntakeItem::TITLES))],
        ], ['asked.required' => 'Ask for at least one thing.']);

        if (ReleaseIntake::query()->where('release_id', $release->id)->where('payee_id', $input['payee_id'])->where('status', ReleaseIntake::OPEN)->exists()) {
            throw ValidationException::withMessages(['payee_id' => __('An intake for this payee is open on this release already.')]);
        }

        $intake = DB::transaction(function () use ($release, $input): ReleaseIntake {
            $intake = ReleaseIntake::query()->create([
                'release_id' => $release->id,
                'payee_id' => $input['payee_id'],
                'note' => $input['note'] ?? null,
                'asked' => array_values(array_unique($input['asked'])),
                'status' => ReleaseIntake::OPEN,
                'opened_at' => now(),
            ]);
            $intake->openItems();

            // Sheets and masters alone ask nothing of a release without tracks.
            if ($intake->items()->doesntExist()) {
                throw ValidationException::withMessages(['asked' => __('The release has no tracks yet to ask a sheet or a master for. Ask for the tracklist too.')]);
            }

            return $intake;
        });

        $people = $intake->people();
        Notification::send($people, new ReleaseIntakeOpened($intake, (string) $release->label()->value('name'), $release->name));

        Inertia::flash('toast', ['type' => 'success', 'message' => $people->isEmpty()
            ? __('Intake opened. No account is linked to :payee yet: invite them under Settings → Team, and they find it under My releases.', ['payee' => $intake->payee->name])
            : __('Intake opened. :payee is emailed and finds it under My releases.', ['payee' => $intake->payee->name])]);

        return back();
    }

    /**
     * Take what was delivered, or mark an item as received that came
     * another way. A form is accepted once the payee has sent it.
     */
    public function accept(ReleaseIntake $intake, ReleaseIntakeItem $item): RedirectResponse
    {
        $this->check($intake, $item);

        abort_unless($item->canBeAccepted(), 409, 'Only something not accepted yet can be accepted.');
        abort_if(in_array($item->kind, ReleaseIntakeItem::FORMS, true) && $item->status !== ReleaseIntakeItem::DELIVERED, 409, 'This is accepted once the payee has sent it.');

        $item->accept();

        Inertia::flash('toast', ['type' => 'success', 'message' => match ($item->kind) {
            ReleaseIntakeItem::TRACKLIST => __('Accepted. The release has the tracks of the list now.'),
            ReleaseIntakeItem::RELEASE_FIELDS => __('Accepted. The release carries these details now.'),
            ReleaseIntakeItem::TRACK_SHEET => __('Accepted. The track now carries what the sheet says.'),
            ReleaseIntakeItem::MASTER => $item->release_file_id ? __('Accepted. The master is the audio of its track now.') : __('Accepted.'),
            ReleaseIntakeItem::COVER => $item->release_file_id ? __('Accepted. This is the cover now; the one before is kept as artwork.') : __('Accepted.'),
            default => __('Accepted.'),
        }]);

        return back();
    }

    public function return(Request $request, ReleaseIntake $intake, ReleaseIntakeItem $item): RedirectResponse
    {
        $this->check($intake, $item);

        abort_unless($item->canBeHandedBack(), 409, 'Only something that was delivered can be handed back.');

        $note = $request->validate(['returned_note' => ['required', 'string', 'max:2000']])['returned_note'];

        $item->handBack($note);
        $intake->refreshStatus();

        Notification::send($intake->people(), new ReleaseIntakeItemReturned($intake, $item->title, $note));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Handed back. The payee is told why and can deliver again.')]);

        return back();
    }

    /**
     * Stop asking: the payee no longer sees it, and what was accepted stays.
     */
    public function close(ReleaseIntake $intake): RedirectResponse
    {
        $intake->update(['status' => ReleaseIntake::CLOSED]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Intake closed.')]);

        return back();
    }

    private function check(ReleaseIntake $intake, ReleaseIntakeItem $item): void
    {
        abort_unless($item->release_intake_id === $intake->id, 404);
        abort_if($intake->status === ReleaseIntake::CLOSED, 409, 'This intake is closed.');
    }
}
