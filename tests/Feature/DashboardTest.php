<?php

use App\Models\Period;
use App\Models\PlayCount;
use App\Models\Track;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('guests are redirected to the login page', function () {
    $response = $this->get(route('dashboard'));
    $response->assertRedirect(route('login'));
});

test('users without a label are sent to create one', function () {
    $this->actingAs(User::factory()->create());

    $this->get(route('dashboard'))->assertRedirect(route('labels.create'));
});

test('label admins can visit the dashboard', function () {
    $this->actingAs(labelAdmin(currentLabel()));

    $this->get(route('dashboard'))->assertOk();
});

test('the dashboard counts the periods that have ended since the latest one', function () {
    $label = currentLabel();
    Period::factory()->create(['label_id' => $label->id, 'name' => '2025Q3', 'starts_on' => '2025-07-01', 'ends_on' => '2025-09-30']);
    $this->travelTo('2026-05-10 08:00:00');

    $this->actingAs(labelAdmin($label))
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('attention.periods_due', 2));
});

test('the dashboard counts the tracks whose title a platform writes differently', function () {
    $label = currentLabel();
    $track = Track::factory()->create(['label_id' => $label->id, 'name' => 'Example Track']);
    PlayCount::factory()->create(['label_id' => $label->id, 'track_id' => $track->id, 'track_name' => 'Exampel Track']);
    PlayCount::factory()->create(['label_id' => $label->id, 'track_id' => Track::factory()->create(['label_id' => $label->id, 'name' => 'Sample Track']), 'track_name' => 'Sample Track']);

    $this->actingAs(labelAdmin($label))
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('attention.titles_differing', 1));
});
