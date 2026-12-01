<?php

use App\Enums\LabelRole;
use App\Models\Contract;
use App\Models\ContractSplit;
use App\Models\Label;
use App\Models\Payee;
use App\Models\Payout;
use App\Models\Period;
use App\Models\Release;
use App\Models\Statement;
use App\Models\Track;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Royalties\PayoutService;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * Create a payee who gets half of the given income, paid in February 2026.
 */
function payeeEarningHalf(Label $label, string $name, string $income): Payee
{
    $payee = Payee::factory()->create(['label_id' => $label->id, 'name' => $name]);
    $contract = Contract::factory()->create(['label_id' => $label->id, 'name' => "{$name} contract"]);
    ContractSplit::factory()->create(['contract_id' => $contract->id, 'payee_id' => $payee->id, 'split_amount' => '0.5']);
    $release = Release::factory()->create(['label_id' => $label->id, 'name' => "{$name} release"]);
    Track::factory()->create(['label_id' => $label->id, 'release_id' => $release->id, 'contract_id' => $contract->id]);
    Transaction::factory()->create([
        'label_id' => $label->id, 'release_id' => $release->id, 'total' => $income, 'format' => 'Download Track',
        'timestamp' => '2026-02-01', 'paid_timestamp' => '2026-02-15',
    ]);

    return $payee;
}

test('the period list shows the newest period first with its payouts and current statements', function () {
    $label = Label::factory()->create();
    $payee = Payee::factory()->create(['label_id' => $label->id]);
    $first = Period::factory()->create(['label_id' => $label->id, 'name' => '2026 Q1', 'starts_on' => '2026-01-01', 'ends_on' => '2026-03-31']);
    Period::factory()->create(['label_id' => $label->id, 'name' => '2026 Q2', 'starts_on' => '2026-04-01', 'ends_on' => '2026-06-30', 'closed_at' => now()]);
    Period::factory()->create(['label_id' => Label::factory(), 'name' => 'Foreign']);
    Payout::factory()->count(2)->create(['label_id' => $label->id, 'period_id' => $first->id, 'payee_id' => $payee->id, 'total' => '15']);
    Statement::factory()->create(['label_id' => $label->id, 'period_id' => $first->id, 'payee_id' => $payee->id]);
    Statement::factory()->create(['label_id' => $label->id, 'period_id' => $first->id, 'payee_id' => $payee->id, 'archived' => true]);

    $this->actingAs(labelAdmin($label))
        ->get(route('periods.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('periods/index')
            ->has('periods.data', 2)
            ->where('periods.data.0.name', '2026 Q2')
            ->where('periods.data.0.closed', true)
            ->where('periods.data.0.payouts_count', 0)
            ->where('periods.data.0.statements_count', 0)
            ->where('periods.data.0.paid', '0.000000000000000')
            ->where('periods.data.1.id', $first->id)
            ->where('periods.data.1.starts_on', '2026-01-01')
            ->where('periods.data.1.ends_on', '2026-03-31')
            ->where('periods.data.1.closed', false)
            ->where('periods.data.1.payouts_count', 2)
            ->where('periods.data.1.statements_count', 1)
            ->where('periods.data.1.paid', fn (string $paid) => (float) $paid === 30.0));
});

test('the last full quarter is suggested when the label has no period', function (string $today, array $suggestion) {
    $label = Label::factory()->create();
    Period::factory()->create(['label_id' => Label::factory(), 'starts_on' => '2030-01-01', 'ends_on' => '2030-03-31']);
    $this->travelTo($today);

    $this->actingAs(labelAdmin($label))
        ->get(route('periods.index'))
        ->assertInertia(fn (Assert $page) => $page->where('plan.rhythm', 'quarter')->where('plan.next.quarter', $suggestion)->where('plan.due', []));
})->with([
    'in the middle of a quarter' => ['2026-11-18 12:00:00', ['name' => '2026 Q3', 'starts_on' => '2026-07-01', 'ends_on' => '2026-09-30']],
    'on the first day of a year' => ['2026-01-01 00:30:00', ['name' => '2025 Q4', 'starts_on' => '2025-10-01', 'ends_on' => '2025-12-31']],
    'on the last day of a short month' => ['2026-06-30 23:00:00', ['name' => '2026 Q1', 'starts_on' => '2026-01-01', 'ends_on' => '2026-03-31']],
]);

test('the period after the latest one is suggested in the rhythm of the latest', function (array $latest, string $rhythm, array $suggestion) {
    $label = Label::factory()->create();
    Period::factory()->create(['label_id' => $label->id, 'name' => 'Earlier', 'starts_on' => '2025-01-01', 'ends_on' => '2025-03-31']);
    Period::factory()->create(['label_id' => $label->id, 'name' => 'Latest', ...$latest]);
    $this->travelTo('2026-11-18 12:00:00');

    $this->actingAs(labelAdmin($label))
        ->get(route('periods.index'))
        ->assertInertia(fn (Assert $page) => $page->where('plan.rhythm', $rhythm)->where("plan.next.{$rhythm}", $suggestion));
})->with([
    'a quarter after a quarter' => [['starts_on' => '2026-01-01', 'ends_on' => '2026-03-31'], 'quarter', ['name' => '2026 Q2', 'starts_on' => '2026-04-01', 'ends_on' => '2026-06-30']],
    'a year after a whole year' => [['starts_on' => '2026-01-01', 'ends_on' => '2026-12-31'], 'year', ['name' => '2027', 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31']],
    'a half year after a half year' => [['starts_on' => '2026-01-01', 'ends_on' => '2026-06-30'], 'half', ['name' => '2026 H2', 'starts_on' => '2026-07-01', 'ends_on' => '2026-12-31']],
    'a month after a month' => [['starts_on' => '2026-11-01', 'ends_on' => '2026-11-30'], 'month', ['name' => '2026-12', 'starts_on' => '2026-12-01', 'ends_on' => '2026-12-31']],
    'the rhythm of the period before after dates of no rhythm' => [['starts_on' => '2026-01-01', 'ends_on' => '2026-02-10'], 'quarter', ['name' => '2026 Q1', 'starts_on' => '2026-02-11', 'ends_on' => '2026-03-31']],
]);

test('the periods that have ended since the latest one are due, named the way the latest is', function (string $today, array $latest, array $due) {
    $label = Label::factory()->create();
    Period::factory()->create(['label_id' => $label->id, ...$latest]);
    Period::factory()->create(['label_id' => Label::factory(), 'name' => 'Foreign', 'starts_on' => '2030-01-01', 'ends_on' => '2030-12-31']);
    $this->travelTo($today);

    $this->actingAs(labelAdmin($label))
        ->get(route('periods.index'))
        ->assertInertia(fn (Assert $page) => $page->where('plan.due', $due));
})->with([
    'quarters without a space, over the turn of a year' => ['2026-07-01 08:00:00', ['name' => '2025Q3', 'starts_on' => '2025-07-01', 'ends_on' => '2025-09-30'], [
        ['name' => '2025Q4', 'starts_on' => '2025-10-01', 'ends_on' => '2025-12-31'],
        ['name' => '2026Q1', 'starts_on' => '2026-01-01', 'ends_on' => '2026-03-31'],
        ['name' => '2026Q2', 'starts_on' => '2026-04-01', 'ends_on' => '2026-06-30'],
    ]],
    'nothing on the last day of the next quarter' => ['2025-12-31 23:00:00', ['name' => '2025Q3', 'starts_on' => '2025-07-01', 'ends_on' => '2025-09-30'], []],
    'half years with the half in front' => ['2027-02-01 08:00:00', ['name' => 'H1/2026', 'starts_on' => '2026-01-01', 'ends_on' => '2026-06-30'], [
        ['name' => 'H2/2026', 'starts_on' => '2026-07-01', 'ends_on' => '2026-12-31'],
    ]],
    'years with a prefix' => ['2027-03-01 08:00:00', ['name' => 'FY 2025', 'starts_on' => '2025-01-01', 'ends_on' => '2025-12-31'], [
        ['name' => 'FY 2026', 'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31'],
    ]],
    'months whose number is also in the year' => ['2013-02-15 08:00:00', ['name' => '12/2012', 'starts_on' => '2012-12-01', 'ends_on' => '2012-12-31'], [
        ['name' => '01/2013', 'starts_on' => '2013-01-01', 'ends_on' => '2013-01-31'],
    ]],
    'a name of its own falls back to the year and quarter' => ['2026-07-01 08:00:00', ['name' => 'Spring', 'starts_on' => '2026-01-01', 'ends_on' => '2026-03-31'], [
        ['name' => '2026 Q2', 'starts_on' => '2026-04-01', 'ends_on' => '2026-06-30'],
    ]],
    'a month written out keeps no number to count on' => ['2013-02-15 08:00:00', ['name' => '2012 Dec', 'starts_on' => '2012-12-01', 'ends_on' => '2012-12-31'], [
        ['name' => '2013-01', 'starts_on' => '2013-01-01', 'ends_on' => '2013-01-31'],
    ]],
]);

test('the periods due are created in one go', function () {
    $label = Label::factory()->create();
    Period::factory()->create(['label_id' => $label->id, 'name' => '2025Q3', 'starts_on' => '2025-07-01', 'ends_on' => '2025-09-30']);
    $this->travelTo('2026-05-10 08:00:00');

    $this->actingAs(labelAdmin($label))
        ->post(route('periods.due'))
        ->assertRedirect(route('periods.index'))
        ->assertInertiaFlash('toast.message', '2 periods created.');

    $this->assertDatabaseCount('periods', 3);
    $this->assertDatabaseHas('periods', ['label_id' => $label->id, 'name' => '2025Q4', 'starts_on' => '2025-10-01', 'ends_on' => '2025-12-31']);
    $this->assertDatabaseHas('periods', ['label_id' => $label->id, 'name' => '2026Q1', 'starts_on' => '2026-01-01', 'ends_on' => '2026-03-31']);
});

test('a single period due opens once it is created, and nothing is created when none is due', function () {
    $label = Label::factory()->create();
    Period::factory()->create(['label_id' => $label->id, 'name' => '2025Q3', 'starts_on' => '2025-07-01', 'ends_on' => '2025-09-30']);
    $this->travelTo('2026-01-10 08:00:00');
    $this->actingAs(labelAdmin($label));

    $response = $this->post(route('periods.due'));

    $created = Period::query()->withoutGlobalScopes()->where('name', '2025Q4')->sole();
    $response->assertRedirect(route('periods.show', $created))->assertInertiaFlash('toast.message', '1 period created.');

    $this->post(route('periods.due'))->assertRedirect(route('periods.index'))->assertInertiaFlash('toast.message', '0 periods created.');
    $this->assertDatabaseCount('periods', 2);
});

test('all drafts of a period are published at once', function () {
    $label = Label::factory()->create();
    $period = Period::factory()->create(['label_id' => $label->id]);
    [$first, $second, $third] = Payee::factory()->count(3)->create(['label_id' => $label->id]);
    $draft = Statement::factory()->create(['label_id' => $label->id, 'period_id' => $period->id, 'payee_id' => $first->id]);
    $published = Statement::factory()->create(['label_id' => $label->id, 'period_id' => $period->id, 'payee_id' => $second->id, 'published_at' => '2026-04-05 10:00:00']);
    $revision = Statement::factory()->create(['label_id' => $label->id, 'period_id' => $period->id, 'payee_id' => $second->id, 'revision_of_id' => $published->id]);
    $archived = Statement::factory()->create(['label_id' => $label->id, 'period_id' => $period->id, 'payee_id' => $third->id, 'archived' => true]);
    $elsewhere = Statement::factory()->create(['label_id' => $label->id, 'period_id' => Period::factory()->create(['label_id' => $label->id, 'starts_on' => '2026-04-01', 'ends_on' => '2026-06-30']), 'payee_id' => $first->id]);
    $this->travelTo('2026-04-20 09:00:00');

    $this->actingAs(labelAdmin($label))
        ->from(route('periods.show', $period))
        ->post(route('periods.publish', $period))
        ->assertRedirect(route('periods.show', $period))
        ->assertInertiaFlash('toast.message', '2 statements published to their payees.');

    $this->assertDatabaseHas('statements', ['id' => $draft->id, 'published_at' => '2026-04-20 09:00:00', 'archived' => false]);
    $this->assertDatabaseHas('statements', ['id' => $revision->id, 'published_at' => '2026-04-20 09:00:00', 'archived' => false]);
    $this->assertDatabaseHas('statements', ['id' => $published->id, 'archived' => true]);
    $this->assertDatabaseHas('statements', ['id' => $archived->id, 'published_at' => null]);
    $this->assertDatabaseHas('statements', ['id' => $elsewhere->id, 'published_at' => null]);
});

test('every ended period not published yet gets fresh statements published in one go', function () {
    $label = Label::factory()->create();
    $payee = payeeEarningHalf($label, 'Example Artist', '100');
    $q1 = Period::factory()->create(['label_id' => $label->id, 'name' => '2026 Q1', 'starts_on' => '2026-01-01', 'ends_on' => '2026-03-31']);
    // Made before the income came in: publishing it as it is would show nothing earned.
    $stale = Statement::factory()->create(['label_id' => $label->id, 'period_id' => $q1->id, 'payee_id' => $payee->id, 'payable' => 0]);
    $q2 = Period::factory()->create(['label_id' => $label->id, 'name' => '2026 Q2', 'starts_on' => '2026-04-01', 'ends_on' => '2026-06-30']);
    $sent = Statement::factory()->create(['label_id' => $label->id, 'period_id' => $q2->id, 'payee_id' => $payee->id, 'published_at' => '2026-07-05 10:00:00']);
    $running = Period::factory()->create(['label_id' => $label->id, 'name' => '2026 Q3', 'starts_on' => '2026-07-01', 'ends_on' => '2026-09-30']);
    $this->travelTo('2026-08-20 09:00:00');

    $this->actingAs(labelAdmin($label))->get(route('periods.index'))->assertInertia(fn (Assert $page) => $page->where('unpublished', ['2026 Q1']));

    $this->post(route('periods.publish-all'))->assertInertiaFlash('toast.message', '1 statement of 2026 Q1 published to its payee.');

    expect(Statement::query()->where('period_id', $q1->id)->where('archived', false)->sole())
        ->id->not->toBe($stale->id)->payable->toEqual(50)->published_at->not->toBeNull()
        ->and($sent->refresh()->archived)->toBeFalse()
        ->and(Statement::query()->where('period_id', $q2->id)->count())->toBe(1)
        ->and(Statement::query()->where('period_id', $running->id)->exists())->toBeFalse();
});

test('a period can be created', function () {
    $label = Label::factory()->create();

    $response = $this->actingAs(labelAdmin($label))
        ->post(route('periods.store'), ['name' => '2026 Q1', 'starts_on' => '2026-01-01', 'ends_on' => '2026-03-31']);

    $period = Period::query()->withoutGlobalScopes()->sole();
    $response->assertRedirect(route('periods.show', $period))->assertInertiaFlash('toast.message', 'Period created.');
    $this->assertDatabaseHas('periods', [
        'label_id' => $label->id, 'name' => '2026 Q1', 'starts_on' => '2026-01-01', 'ends_on' => '2026-03-31', 'closed_at' => null,
    ]);
});

test('a period needs a name and both dates', function () {
    $label = Label::factory()->create();

    $this->actingAs(labelAdmin($label))
        ->post(route('periods.store'), [])
        ->assertSessionHasErrors(['name', 'starts_on', 'ends_on']);

    $this->assertDatabaseCount('periods', 0);
});

test('a period with invalid dates is rejected', function (string $field, array $input) {
    $label = Label::factory()->create();

    $this->actingAs(labelAdmin($label))
        ->post(route('periods.store'), ['name' => '2026 Q1', 'starts_on' => '2026-01-01', 'ends_on' => '2026-03-31', ...$input])
        ->assertSessionHasErrors($field);

    $this->assertDatabaseCount('periods', 0);
})->with([
    'end before the start' => ['ends_on', ['ends_on' => '2025-12-31']],
    'start that is no date' => ['starts_on', ['starts_on' => 'someday']],
    'end that is no date' => ['ends_on', ['ends_on' => 'someday']],
    'name above 255 characters' => ['name', ['name' => str_repeat('a', 256)]],
]);

test('a period may last a single day', function () {
    $label = Label::factory()->create();

    $this->actingAs(labelAdmin($label))
        ->post(route('periods.store'), ['name' => 'One day', 'starts_on' => '2026-01-01', 'ends_on' => '2026-01-01'])
        ->assertSessionHasNoErrors();

    $this->assertDatabaseHas('periods', ['name' => 'One day']);
});

test('a period touching the dates of another one is rejected and names it', function (string $startsOn, string $endsOn) {
    $label = Label::factory()->create();
    Period::factory()->create(['label_id' => $label->id, 'name' => '2026 Q1', 'starts_on' => '2026-01-01', 'ends_on' => '2026-03-31']);

    $this->actingAs(labelAdmin($label))
        ->post(route('periods.store'), ['name' => 'Overlap', 'starts_on' => $startsOn, 'ends_on' => $endsOn])
        ->assertSessionHasErrors(['starts_on' => 'These dates overlap with the period "2026 Q1". A transaction may only count in one period.']);

    $this->assertDatabaseMissing('periods', ['name' => 'Overlap']);
})->with([
    'starts on its last day' => ['2026-03-31', '2026-06-30'],
    'ends on its first day' => ['2025-10-01', '2026-01-01'],
    'lies inside it' => ['2026-02-01', '2026-02-28'],
    'encloses it' => ['2025-12-01', '2026-04-30'],
]);

test('periods may follow one another without a gap', function (string $startsOn, string $endsOn) {
    $label = Label::factory()->create();
    Period::factory()->create(['label_id' => $label->id, 'name' => '2026 Q1', 'starts_on' => '2026-01-01', 'ends_on' => '2026-03-31']);

    $this->actingAs(labelAdmin($label))
        ->post(route('periods.store'), ['name' => 'Neighbour', 'starts_on' => $startsOn, 'ends_on' => $endsOn])
        ->assertSessionHasNoErrors();

    $this->assertDatabaseHas('periods', ['name' => 'Neighbour', 'label_id' => $label->id]);
})->with([
    'the day after' => ['2026-04-01', '2026-06-30'],
    'the day before' => ['2025-10-01', '2025-12-31'],
]);

test('a period of another label does not block the same dates', function () {
    $label = Label::factory()->create();
    Period::factory()->create(['label_id' => Label::factory(), 'starts_on' => '2026-01-01', 'ends_on' => '2026-03-31']);

    $this->actingAs(labelAdmin($label))
        ->post(route('periods.store'), ['name' => 'Ours', 'starts_on' => '2026-01-01', 'ends_on' => '2026-03-31'])
        ->assertSessionHasNoErrors();

    $this->assertDatabaseHas('periods', ['name' => 'Ours', 'label_id' => $label->id]);
});

test('a period can be renamed and moved within its own dates', function () {
    $label = Label::factory()->create();
    $period = Period::factory()->create(['label_id' => $label->id, 'name' => '2026 Q1', 'starts_on' => '2026-01-01', 'ends_on' => '2026-03-31']);

    $this->actingAs(labelAdmin($label))
        ->from(route('periods.show', $period))
        ->put(route('periods.update', $period), ['name' => 'First quarter', 'starts_on' => '2026-01-15', 'ends_on' => '2026-03-15'])
        ->assertRedirect(route('periods.show', $period))
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast.message', 'Period saved.');

    $this->assertDatabaseHas('periods', ['id' => $period->id, 'name' => 'First quarter', 'starts_on' => '2026-01-15', 'ends_on' => '2026-03-15']);
});

test('a period cannot be moved onto another period', function () {
    $label = Label::factory()->create();
    Period::factory()->create(['label_id' => $label->id, 'name' => '2026 Q1', 'starts_on' => '2026-01-01', 'ends_on' => '2026-03-31']);
    $period = Period::factory()->create(['label_id' => $label->id, 'name' => '2026 Q2', 'starts_on' => '2026-04-01', 'ends_on' => '2026-06-30']);

    $this->actingAs(labelAdmin($label))
        ->put(route('periods.update', $period), ['name' => '2026 Q2', 'starts_on' => '2026-03-31', 'ends_on' => '2026-06-30'])
        ->assertSessionHasErrors(['starts_on' => 'These dates overlap with the period "2026 Q1". A transaction may only count in one period.']);

    $this->assertDatabaseHas('periods', ['id' => $period->id, 'starts_on' => '2026-04-01']);
});

test('updating a period with an end before its start changes nothing', function () {
    $label = Label::factory()->create();
    $period = Period::factory()->create(['label_id' => $label->id, 'name' => '2026 Q1']);

    $this->actingAs(labelAdmin($label))
        ->put(route('periods.update', $period), ['name' => 'Changed', 'starts_on' => '2026-03-01', 'ends_on' => '2026-02-01'])
        ->assertSessionHasErrors('ends_on');

    $this->assertDatabaseHas('periods', ['id' => $period->id, 'name' => '2026 Q1']);
});

test('a period without payouts can be deleted', function () {
    $label = Label::factory()->create();
    $period = Period::factory()->create(['label_id' => $label->id]);

    $this->actingAs(labelAdmin($label))
        ->delete(route('periods.destroy', $period))
        ->assertRedirect(route('periods.index'))
        ->assertInertiaFlash('toast.message', 'Period deleted.');

    $this->assertModelMissing($period);
});

test('a period with payouts cannot be deleted', function () {
    $label = Label::factory()->create();
    $period = Period::factory()->create(['label_id' => $label->id]);
    $payout = Payout::factory()->create(['label_id' => $label->id, 'period_id' => $period->id, 'payee_id' => Payee::factory()->create(['label_id' => $label->id])]);

    $this->actingAs(labelAdmin($label))
        ->from(route('periods.show', $period))
        ->delete(route('periods.destroy', $period))
        ->assertRedirect(route('periods.show', $period))
        ->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'This period has payouts or published statements and cannot be deleted.']);

    $this->assertModelExists($period);
    $this->assertModelExists($payout);
});

test('a period of another label cannot be opened, changed or deleted', function () {
    $label = Label::factory()->create();
    $foreign = Period::factory()->create(['label_id' => Label::factory(), 'name' => 'Theirs']);
    $payee = Payee::factory()->create(['label_id' => $label->id]);
    $admin = labelAdmin($label);

    $this->actingAs($admin)->get(route('periods.show', $foreign->id))->assertNotFound();
    $this->actingAs($admin)->get(route('periods.payee', [$foreign->id, $payee->id]))->assertNotFound();
    $this->actingAs($admin)->put(route('periods.update', $foreign->id), ['name' => 'Hijacked', 'starts_on' => '2026-01-01', 'ends_on' => '2026-03-31'])->assertNotFound();
    $this->actingAs($admin)->post(route('periods.statements', $foreign->id))->assertNotFound();
    $this->actingAs($admin)->post(route('periods.publish', $foreign->id))->assertNotFound();
    $this->actingAs($admin)->delete(route('periods.destroy', $foreign->id))->assertNotFound();

    $this->assertDatabaseHas('periods', ['id' => $foreign->id, 'name' => 'Theirs']);
    $this->assertDatabaseCount('statements', 0);
});

test('the payee breakdown shows what the payee earned in the period', function () {
    $label = Label::factory()->create(['currency' => 'EUR']);
    $period = Period::factory()->create(['label_id' => $label->id, 'name' => '2026 Q1']);
    $payee = payeeEarningHalf($label, 'Example Artist', '100');
    payeeEarningHalf($label, 'Other Artist', '300');

    $this->actingAs(labelAdmin($label))
        ->get(route('periods.payee', [$period, $payee]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('periods/payee')
            ->where('period', ['id' => $period->id, 'name' => '2026 Q1', 'starts_on' => '2026-01-01', 'ends_on' => '2026-03-31'])
            ->where('payee', ['id' => $payee->id, 'name' => 'Example Artist'])
            ->where('currency', 'EUR')
            ->where('statement.payee_id', $payee->id)
            ->where('statement.currency', 'EUR')
            ->where('statement.period.name', '2026 Q1')
            ->where('statement.totals.income', '100.000000000000000')
            ->where('statement.totals.payee_share', '50.000000000000000')
            ->where('statement.totals.outstanding', '50.000000000000000')
            ->has('statement.ledgers', 1)
            ->where('statement.ledgers.0.ledger_name', 'Primary')
            ->where('statement.ledgers.0.releases.0.release_name', 'Example Artist release')
            ->has('statement.income_rows', 1)
            ->where('statement.income_rows.0.format', 'Download Track')
            ->where('statement.income_rows.0.payee_share', '50.000000000000000'));
});

test('the payee breakdown is empty for a payee without activity', function () {
    $label = Label::factory()->create();
    $period = Period::factory()->create(['label_id' => $label->id]);
    $payee = Payee::factory()->create(['label_id' => $label->id, 'name' => 'Example Artist']);
    payeeEarningHalf($label, 'Other Artist', '300');

    $this->actingAs(labelAdmin($label))
        ->get(route('periods.payee', [$period, $payee]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('payee', ['id' => $payee->id, 'name' => 'Example Artist'])
            ->where('statement', null));
});

test('the payee breakdown of a payee of another label is not found', function () {
    $label = Label::factory()->create();
    $period = Period::factory()->create(['label_id' => $label->id]);
    $foreign = Payee::factory()->create(['label_id' => Label::factory()]);

    $this->actingAs(labelAdmin($label))
        ->get(route('periods.payee', [$period->id, $foreign->id]))
        ->assertNotFound();
});

test('statements are generated for every payee with activity', function () {
    $label = Label::factory()->create();
    $period = Period::factory()->create(['label_id' => $label->id, 'name' => '2026 Q1']);
    $first = payeeEarningHalf($label, 'Example Artist', '100');
    $second = payeeEarningHalf($label, 'Other Artist', '300');
    $idle = Payee::factory()->create(['label_id' => $label->id]);

    $this->actingAs(labelAdmin($label))
        ->from(route('periods.show', $period))
        ->post(route('periods.statements', $period))
        ->assertRedirect(route('periods.show', $period))
        ->assertInertiaFlash('toast.message', '2 statements generated.');

    $this->assertDatabaseCount('statements', 2);
    $this->assertDatabaseHas('statements', ['label_id' => $label->id, 'period_id' => $period->id, 'payee_id' => $first->id, 'name' => 'Example Artist – 2026 Q1', 'payable' => 50, 'archived' => false, 'published_at' => null]);
    $this->assertDatabaseHas('statements', ['period_id' => $period->id, 'payee_id' => $second->id, 'name' => 'Other Artist – 2026 Q1', 'payable' => 150]);
    $this->assertDatabaseMissing('statements', ['payee_id' => $idle->id]);
});

test('a statement can be generated for a single payee', function () {
    $label = Label::factory()->create();
    $period = Period::factory()->create(['label_id' => $label->id]);
    $first = payeeEarningHalf($label, 'Example Artist', '100');
    payeeEarningHalf($label, 'Other Artist', '300');

    $this->actingAs(labelAdmin($label))
        ->post(route('periods.statements', $period), ['payee_id' => $first->id])
        ->assertRedirect()
        ->assertInertiaFlash('toast.message', '1 statement generated.');

    $this->assertDatabaseCount('statements', 1);
    $this->assertDatabaseHas('statements', ['payee_id' => $first->id, 'period_id' => $period->id]);
});

test('no statement is generated for a payee without activity or of another label', function (bool $ownLabel) {
    $label = Label::factory()->create();
    $period = Period::factory()->create(['label_id' => $label->id]);
    payeeEarningHalf($label, 'Example Artist', '100');
    $payee = Payee::factory()->create(['label_id' => $ownLabel ? $label->id : Label::factory()]);

    $this->actingAs(labelAdmin($label))
        ->post(route('periods.statements', $period), ['payee_id' => $payee->id])
        ->assertRedirect()
        ->assertInertiaFlash('toast.message', '0 statements generated.');

    $this->assertDatabaseCount('statements', 0);
})->with([
    'payee without activity' => [true],
    'payee of another label' => [false],
]);

test('a revision of a published statement is a draft and the published one stays with the payee until then', function () {
    $label = Label::factory()->create();
    $period = Period::factory()->create(['label_id' => $label->id]);
    $payee = payeeEarningHalf($label, 'Example Artist', '100');
    $published = Statement::factory()->create(['label_id' => $label->id, 'period_id' => $period->id, 'payee_id' => $payee->id, 'published_at' => '2026-04-05 10:00:00']);

    $this->actingAs(labelAdmin($label))
        ->post(route('periods.statements', $period), ['payee_id' => $payee->id])
        ->assertRedirect();

    $this->assertDatabaseHas('statements', ['id' => $published->id, 'archived' => false, 'published_at' => '2026-04-05 10:00:00']);
    $this->assertDatabaseHas('statements', ['revision_of_id' => $published->id, 'archived' => false, 'published_at' => null, 'payable' => 50]);

    $revision = Statement::query()->withoutGlobalScopes()->where('revision_of_id', $published->id)->sole();
    $this->post(route('statements.publish', $revision->id))->assertRedirect();

    $this->assertDatabaseHas('statements', ['id' => $published->id, 'archived' => true]);
    expect($revision->refresh()->published_at)->not->toBeNull();
});

test('the next period is suggested without overlapping the latest one', function (string $today, ?array $latest, array $expected) {
    $label = Label::factory()->create();

    if ($latest !== null) {
        Period::factory()->create(['label_id' => $label->id, 'starts_on' => $latest[0], 'ends_on' => $latest[1]]);
    }

    $this->travelTo($today);

    $this->actingAs(labelAdmin($label))->get(route('periods.index'))
        ->assertInertia(fn (Assert $page) => $page->where('plan.next.quarter', $expected));
})->with([
    'the last full quarter on the last day of a year' => ['2026-12-31', null, ['name' => '2026 Q3', 'starts_on' => '2026-07-01', 'ends_on' => '2026-09-30']],
    'the rest of the quarter after a period ending mid-quarter' => ['2026-08-01', ['2026-04-01', '2026-05-15'], ['name' => '2026 Q2', 'starts_on' => '2026-05-16', 'ends_on' => '2026-06-30']],
    'the following quarter after a full quarter' => ['2026-08-01', ['2026-01-01', '2026-03-31'], ['name' => '2026 Q2', 'starts_on' => '2026-04-01', 'ends_on' => '2026-06-30']],
]);

test('a period with a published statement cannot be deleted', function () {
    $label = Label::factory()->create();
    $period = Period::factory()->create(['label_id' => $label->id]);
    Statement::factory()->create(['label_id' => $label->id, 'period_id' => $period->id, 'published_at' => now()]);

    $this->actingAs(labelAdmin($label))->delete(route('periods.destroy', $period->id));

    $this->assertDatabaseHas('periods', ['id' => $period->id]);
    $this->assertDatabaseCount('statements', 1);
});

test('a payee cannot create periods or generate or publish statements', function () {
    $label = Label::factory()->create();
    $period = Period::factory()->create(['label_id' => $label->id]);
    Statement::factory()->create(['label_id' => $label->id, 'period_id' => $period->id]);
    $payee = payeeEarningHalf($label, 'Example Artist', '100');
    $user = User::factory()->create(['current_label_id' => $label->id]);
    $label->users()->attach($user, ['role' => LabelRole::Payee->value, 'payee_id' => $payee->id]);

    $this->actingAs($user)->post(route('periods.store'), ['name' => 'Sneaky', 'starts_on' => '2027-01-01', 'ends_on' => '2027-03-31'])->assertForbidden();
    $this->actingAs($user)->post(route('periods.statements', $period))->assertForbidden();
    $this->actingAs($user)->post(route('periods.due'))->assertForbidden();
    $this->actingAs($user)->post(route('periods.publish', $period))->assertForbidden();
    $this->actingAs($user)->get(route('periods.payee', [$period, $payee]))->assertRedirect(route('portal.index'));

    $this->assertDatabaseCount('periods', 1);
    $this->assertDatabaseCount('statements', 1);
    $this->assertDatabaseHas('statements', ['published_at' => null]);
});

test('a period with payouts can be renamed but keeps its dates', function () {
    $label = Label::factory()->create();
    $period = Period::factory()->create(['label_id' => $label->id]);
    Payout::factory()->create(['label_id' => $label->id, 'period_id' => $period->id, 'payee_id' => Payee::factory()->create(['label_id' => $label->id])]);
    $this->actingAs(labelAdmin($label));

    $this->put(route('periods.update', $period), ['name' => 'First quarter', 'starts_on' => '2026-01-01', 'ends_on' => '2026-03-31'])
        ->assertSessionHasNoErrors();
    $this->put(route('periods.update', $period), ['name' => 'First quarter', 'starts_on' => '2026-01-01', 'ends_on' => '2026-04-30'])
        ->assertSessionHasErrors(['starts_on' => 'This period has payouts, so its dates can no longer change.']);

    expect($period->refresh()->name)->toBe('First quarter')
        ->and($period->ends_on->toDateString())->toBe('2026-03-31');
});

test('publishing the drafts publishes only the newest draft of a payee', function () {
    $label = Label::factory()->create();
    $period = Period::factory()->create(['label_id' => $label->id]);
    $payee = Payee::factory()->create(['label_id' => $label->id]);
    $older = Statement::factory()->create(['label_id' => $label->id, 'period_id' => $period->id, 'payee_id' => $payee->id]);
    $newer = Statement::factory()->create(['label_id' => $label->id, 'period_id' => $period->id, 'payee_id' => $payee->id, 'revision_of_id' => $older->id]);

    $this->actingAs(labelAdmin($label))
        ->post(route('periods.publish', $period))
        ->assertInertiaFlash('toast.message', '1 statement published to its payee.');

    expect($newer->refresh())->published_at->not->toBeNull()->archived->toBeFalse()
        ->and($older->refresh())->published_at->toBeNull()->archived->toBeTrue();
});

test('all published statements of a period can be taken back to drafts in one go', function () {
    $label = Label::factory()->create();
    $period = Period::factory()->create(['label_id' => $label->id]);
    $other = Period::factory()->create(['label_id' => $label->id, 'starts_on' => '2026-04-01', 'ends_on' => '2026-06-30']);
    [$first, $second] = Payee::factory()->count(2)->create(['label_id' => $label->id]);
    $one = Statement::factory()->create(['label_id' => $label->id, 'period_id' => $period->id, 'payee_id' => $first->id, 'published_at' => now()]);
    $two = Statement::factory()->create(['label_id' => $label->id, 'period_id' => $period->id, 'payee_id' => $second->id, 'published_at' => now()]);
    $elsewhere = Statement::factory()->create(['label_id' => $label->id, 'period_id' => $other->id, 'payee_id' => $first->id, 'published_at' => now()]);

    $this->actingAs(labelAdmin($label))
        ->post(route('periods.unpublish', $period))
        ->assertInertiaFlash('toast.message', '2 statements taken back to drafts.');

    expect($one->refresh()->published_at)->toBeNull()
        ->and($two->refresh()->published_at)->toBeNull()
        ->and($elsewhere->refresh()->published_at)->not->toBeNull();
});

test('a period with nothing to state is closed by publishing and no longer awaits publication', function () {
    $label = Label::factory()->create();
    $empty = Period::factory()->create(['label_id' => $label->id, 'name' => '2026 Q1', 'starts_on' => '2026-01-01', 'ends_on' => '2026-03-31']);
    $this->travelTo('2026-08-20 09:00:00');

    $this->actingAs(labelAdmin($label))->get(route('periods.index'))->assertInertia(fn (Assert $page) => $page->where('unpublished', ['2026 Q1']));

    $this->post(route('periods.publish-all'))
        ->assertInertiaFlash('toast.message', '0 statements of 2026 Q1 published to their payees. 2026 Q1 had nothing to state and is closed.');

    expect($empty->refresh()->closed_at)->not->toBeNull();
    $this->get(route('periods.index'))->assertInertia(fn (Assert $page) => $page->where('unpublished', []));
});

test('a closed period is opened again once it has statements to state', function () {
    $label = Label::factory()->create();
    payeeEarningHalf($label, 'Example Artist', '100');
    $period = Period::factory()->create(['label_id' => $label->id, 'starts_on' => '2026-01-01', 'ends_on' => '2026-03-31', 'closed_at' => now()]);

    $this->actingAs(labelAdmin($label))->post(route('periods.statements', $period));

    expect($period->refresh()->closed_at)->toBeNull();
});

test('an archived published statement does not block deleting a period', function () {
    $label = Label::factory()->create();
    $period = Period::factory()->create(['label_id' => $label->id]);
    Statement::factory()->create(['label_id' => $label->id, 'period_id' => $period->id, 'archived' => true, 'published_at' => now()]);

    $this->actingAs(labelAdmin($label))->delete(route('periods.destroy', $period->id));

    $this->assertModelMissing($period);
});

test('the period page counts income waiting for a paid invoice and names who is settled on a later period', function () {
    $label = Label::factory()->create();
    $first = payeeEarningHalf($label, 'Example Artist', '100');
    $second = payeeEarningHalf($label, 'Other Artist', '300');
    $q1 = Period::factory()->create(['label_id' => $label->id, 'name' => '2026 Q1', 'starts_on' => '2026-01-01', 'ends_on' => '2026-03-31']);
    $q2 = Period::factory()->create(['label_id' => $label->id, 'name' => '2026 Q2', 'starts_on' => '2026-04-01', 'ends_on' => '2026-06-30']);
    Transaction::factory()->count(2)->create(['label_id' => $label->id, 'type' => 'income', 'total' => '10', 'converted_total' => '10', 'paid_timestamp' => null]);
    app(PayoutService::class)->record($q2, $first, '20', '2026-07-10');

    $this->actingAs(labelAdmin($label))
        ->get(route('periods.show', $q1))
        ->assertInertia(fn (Assert $page) => $page
            ->where('waiting.lines', 2)
            ->where('waiting.total', '20.000000000000000')
            ->where('payees', fn ($payees) => collect($payees)->firstWhere('payee_id', $first->id)['settled_on']['name'] === '2026 Q2'
                && collect($payees)->firstWhere('payee_id', $second->id)['settled_on'] === null));
});

test('a payee already paid on a later period cannot be paid on this one', function () {
    $label = Label::factory()->create();
    $payee = payeeEarningHalf($label, 'Example Artist', '100');
    $q1 = Period::factory()->create(['label_id' => $label->id, 'name' => '2026 Q1', 'starts_on' => '2026-01-01', 'ends_on' => '2026-03-31']);
    $q2 = Period::factory()->create(['label_id' => $label->id, 'name' => '2026 Q2', 'starts_on' => '2026-04-01', 'ends_on' => '2026-06-30']);
    app(PayoutService::class)->record($q2, $payee, '20', '2026-07-10');

    $this->actingAs(labelAdmin($label))
        ->post(route('periods.payout', $q1), ['payee_id' => $payee->id, 'total' => '10', 'paid_on' => '2026-07-11'])
        ->assertSessionHasErrors(['total' => 'Book it on 2026 Q2. Example Artist already has a payout there, which settles this period.']);

    expect(Payout::query()->where('period_id', $q1->id)->exists())->toBeFalse();
});

test('all payouts of a period are booked in one go, leaving out payees settled on a later period', function () {
    $label = Label::factory()->create();
    $settled = payeeEarningHalf($label, 'Example Artist', '100');
    $open = payeeEarningHalf($label, 'Other Artist', '300');
    payeeEarningHalf($label, 'Third Artist', '0.01');
    $q1 = Period::factory()->create(['label_id' => $label->id, 'name' => '2026 Q1', 'starts_on' => '2026-01-01', 'ends_on' => '2026-03-31']);
    $q2 = Period::factory()->create(['label_id' => $label->id, 'name' => '2026 Q2', 'starts_on' => '2026-04-01', 'ends_on' => '2026-06-30']);
    app(PayoutService::class)->record($q2, $settled, '20', '2026-07-10');

    $this->actingAs(labelAdmin($label))
        ->post(route('periods.payout-all', $q1), ['paid_on' => '2026-07-15', 'memo' => 'Example batch'])
        ->assertInertiaFlash('toast.message', '1 payout booked.');

    $payout = Payout::query()->where('period_id', $q1->id)->sole();
    expect($payout)->payee_id->toBe($open->id)->total->toEqual(150)->memo->toBe('Example batch')
        ->and($payout->paid_on->toDateString())->toBe('2026-07-15');
});

test('booking all payouts needs a paid date', function () {
    $label = Label::factory()->create();
    $period = Period::factory()->create(['label_id' => $label->id]);

    $this->actingAs(labelAdmin($label))
        ->post(route('periods.payout-all', $period), [])
        ->assertSessionHasErrors('paid_on');
});
