<?php

use App\Models\Label;
use App\Models\Payee;
use App\Models\Release;
use App\Models\Track;
use App\Models\Transaction;

test('a list is filtered from its filter bar, keeps the order and clears its filters in one click', function () {
    $label = Label::factory()->create();
    Release::factory()->create(['label_id' => $label->id, 'name' => 'Alpha Release', 'catalog_number' => 'EX001']);
    Release::factory()->create(['label_id' => $label->id, 'name' => 'Bravo Release', 'catalog_number' => 'EX002']);
    $this->actingAs(labelAdmin($label));

    visit('/releases?sort=name&direction=desc')
        ->assertDontSee('Clear filters')
        ->type('input[type="search"]', 'Alpha')
        ->waitForText('Clear filters')
        ->assertQueryStringHas('search', 'Alpha')
        ->assertQueryStringHas('sort', 'name')
        ->assertSee('Alpha Release')
        ->assertDontSee('Bravo Release')
        ->click('Clear filters')
        ->waitForText('Bravo Release')
        ->assertQueryStringMissing('search')
        ->assertQueryStringHas('sort', 'name')
        ->assertDontSee('Clear filters')
        ->assertNoJavaScriptErrors();
});

test('a link that opens the transaction list for a track shows the filter and can clear it', function () {
    $label = Label::factory()->create();
    $track = Track::factory()->create(['label_id' => $label->id, 'name' => 'Example Track']);
    Transaction::factory()->create(['label_id' => $label->id, 'track_id' => $track->id, 'memo' => 'On the track']);
    Transaction::factory()->create(['label_id' => $label->id, 'memo' => 'Elsewhere']);
    $this->actingAs(labelAdmin($label));

    visit("/transactions?track={$track->id}")
        ->assertSee('Clear filters')
        ->assertSee('On the track')
        ->assertDontSee('Elsewhere')
        ->click('Clear filters')
        ->waitForText('Elsewhere')
        ->assertQueryStringMissing('track')
        ->assertNoJavaScriptErrors();
});

test('the date fields always show the range the figures are computed for, also when it is typed backwards', function () {
    $this->travelTo('2026-06-15');
    $label = Label::factory()->create();
    Transaction::factory()->create(['label_id' => $label->id, 'timestamp' => '2026-05-10', 'paid_timestamp' => '2026-05-10', 'memo' => 'In range']);
    $this->actingAs(labelAdmin($label));

    visit('/transactions?from=2026-05-01&to=2026-05-31')
        ->assertSee('In range')
        ->assertValue('input[aria-label="From"]', '2026-05-01')
        ->fill('input[aria-label="To"]', '2026-04-01')
        ->waitForText('No transaction matches')
        ->assertQueryStringHas('to', '2026-04-01')
        ->assertValue('input[aria-label="From"]', '2026-05-01')
        ->assertValue('input[aria-label="To"]', '2026-04-01')
        ->assertNoJavaScriptErrors();

    visit('/dashboard')
        ->assertValue('input[aria-label="To"]', '2026-06-30')
        ->fill('input[aria-label="To"]', '2024-12-31')
        ->waitForText('No income in this range.')
        ->assertQueryStringHas('to', '2024-12-31')
        ->assertValue('input[aria-label="To"]', '2024-12-31')
        ->assertValue('input[aria-label="From"]', '2025-07-01')
        ->assertNoJavaScriptErrors();
});

test('switching the type of a saved cost shows the amount as it will be stored', function () {
    $label = Label::factory()->create();
    $payee = Payee::factory()->create(['label_id' => $label->id]);
    $cost = Transaction::factory()->create(['label_id' => $label->id, 'type' => 'expense', 'total' => '-250', 'converted_total' => '-250', 'currency' => 'EUR', 'recoupable' => true]);
    $this->actingAs(labelAdmin($label));

    visit("/transactions/{$cost->id}/edit")
        ->assertValue('#total', '250')
        ->select('#type', 'transfer')
        ->assertValue('#total', '-250')
        ->select('#type', 'expense')
        ->assertValue('#total', '250')
        ->select('#type', 'income')
        ->assertValue('#total', '250')
        ->assertSee('Paid by')
        ->assertNoJavaScriptErrors();
});

test('a dropdown with more than ten choices is searched, a shorter one stays the browser\'s own', function () {
    $label = Label::factory()->create();

    foreach (range(1, 11) as $number) {
        Transaction::factory()->create(['label_id' => $label->id, 'retailer' => "Example Store {$number}", 'format' => 'Download Album', 'total' => (string) $number, 'timestamp' => '2026-01-31']);
    }

    Transaction::factory()->create(['label_id' => $label->id, 'retailer' => 'Sample Shop', 'format' => 'Download Album', 'total' => '50', 'timestamp' => '2026-01-31']);
    $this->actingAs(labelAdmin($label));

    $page = visit('/reports')
        ->assertSee('€116.00')
        // Six kinds of use: a select as the browser draws it.
        ->assertPresent('select[aria-label="Kind of use"]:not([aria-hidden])')
        // Twelve platforms: a list with a search box.
        ->click('button[aria-label="Platform"]')
        ->assertSeeIn('[role="listbox"]', 'Example Store 7')
        ->type('input[aria-label="Search"]', 'sample')
        ->assertDontSeeIn('[role="listbox"]', 'Example Store 7');

    // Enter takes the match that is left; the page hears it as a change of the select.
    $page->keys('input[aria-label="Search"]', 'Enter')
        ->waitForText('€50.00')
        ->assertQueryStringHas('platform', 'x-sample-shop')
        ->assertSeeIn('button[aria-label="Platform"]', 'Sample Shop')
        ->click('button[aria-label="Platform"]')
        ->click('[role="option"]:has-text("All platforms")')
        ->waitForText('€116.00')
        ->assertQueryStringMissing('platform')
        ->assertNoJavaScriptErrors();
});

test('a range of dates is chosen from a list, which names the range the two fields show', function () {
    $label = Label::factory()->create();
    $lastYear = now()->year - 1;
    Transaction::factory()->create(['label_id' => $label->id, 'timestamp' => "{$lastYear}-02-10", 'paid_timestamp' => "{$lastYear}-02-10", 'memo' => 'Sold last year']);
    Transaction::factory()->create(['label_id' => $label->id, 'timestamp' => now()->toDateString(), 'paid_timestamp' => now()->toDateString(), 'memo' => 'Sold today']);
    $this->actingAs(labelAdmin($label));

    visit('/transactions')
        ->assertSee('Sold today')
        ->assertValue('select[aria-label="Dates"]', '')
        ->select('select[aria-label="Dates"]', 'last-year')
        ->assertDontSee('Sold today')
        ->assertSee('Sold last year')
        ->assertQueryStringHas('from', "{$lastYear}-01-01")
        ->assertQueryStringHas('to', "{$lastYear}-12-31")
        ->assertValue('input[aria-label="From"]', "{$lastYear}-01-01")
        ->assertValue('select[aria-label="Dates"]', 'last-year')
        // Dates typed by hand that are none of the ranges are named as such.
        ->fill('input[aria-label="From"]', "{$lastYear}-03-01")
        ->waitForText('No transaction matches')
        ->assertValue('select[aria-label="Dates"]', 'other')
        ->select('select[aria-label="Dates"]', 'this-month')
        ->assertSee('Sold today')
        ->assertValue('input[aria-label="From"]', now()->startOfMonth()->toDateString())
        ->assertValue('input[aria-label="To"]', now()->endOfMonth()->toDateString())
        ->select('select[aria-label="Dates"]', '')
        ->assertSee('Sold last year')
        ->assertQueryStringMissing('from')
        ->assertQueryStringMissing('to')
        ->assertNoJavaScriptErrors();

    // The dashboard never shows all time: without dates it is the last twelve months, which the list names.
    visit('/dashboard')
        // In December the last twelve months are this year, and the list says the first of the two.
        ->assertScript('["last-12-months", "this-year"].includes(document.querySelector(\'select[aria-label="Dates"]\').value)', true)
        ->assertScript('document.querySelector(\'select[aria-label="Dates"] option[value=""]\') === null', true)
        ->select('select[aria-label="Dates"]', 'last-year')
        ->assertQueryStringHas('from', "{$lastYear}-01-01")
        ->assertValue('input[aria-label="To"]', "{$lastYear}-12-31")
        ->assertNoJavaScriptErrors();
});
