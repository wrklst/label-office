<?php

use App\Models\DataImport;
use App\Models\Label;
use App\Models\Release;
use App\Models\Transaction;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->label = Label::factory()->create(['currency' => 'EUR']);
    $this->admin = labelAdmin($this->label);
});

test('an import needs cleanup only while lines are still unassigned or unconverted', function () {
    $release = Release::factory()->create(['label_id' => $this->label->id]);
    $import = DataImport::factory()->create(['label_id' => $this->label->id, 'needs_cleanup' => true, 'metadata' => ['unassigned' => 1, 'unconverted' => 0]]);
    $clean = DataImport::factory()->create(['label_id' => $this->label->id, 'needs_cleanup' => true]);
    $line = Transaction::factory()->create(['label_id' => $this->label->id, 'data_import_id' => $import->id, 'release_id' => null]);
    Transaction::factory()->create(['label_id' => $this->label->id, 'data_import_id' => $clean->id, 'release_id' => $release->id]);

    $this->actingAs($this->admin)->get(route('data-imports.index', ['status' => 'needs_cleanup']))->assertInertia(fn (Assert $page) => $page
        ->has('imports.data', 1)->where('imports.data.0.id', $import->id)->where('imports.data.0.needs_cleanup', true)->where('filters.status', 'needs_cleanup'));
    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('attention.imports', 1));

    $line->update(['release_id' => $release->id]);

    $this->get(route('data-imports.index', ['status' => 'needs_cleanup']))->assertInertia(fn (Assert $page) => $page->has('imports.data', 0));
    $this->get(route('data-imports.show', $import))->assertInertia(fn (Assert $page) => $page->where('import.needs_cleanup', false)->where('import.metadata.unassigned', 0));
    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('attention.imports', 0));
});

test('an import is renamed and retagged', function () {
    $import = DataImport::factory()->create(['label_id' => $this->label->id, 'name' => 'Old name', 'tags' => ['old']]);

    $this->actingAs($this->admin)->put(route('data-imports.update', $import), ['name' => 'Example Q3', 'tags' => 'example, 2026'])->assertSessionHasNoErrors();

    expect($import->refresh())->name->toBe('Example Q3')->tags->toBe(['example', '2026']);

    $this->put(route('data-imports.update', $import), ['name' => ''])->assertSessionHasErrors('name');
    $this->put(route('data-imports.update', DataImport::factory()->create()), ['name' => 'Hijacked'])->assertNotFound();
});

test('an import that is still pending long after it was started did not finish', function () {
    $old = DataImport::factory()->create(['label_id' => $this->label->id, 'status' => 'pending', 'created_at' => now()->subHour()]);
    $new = DataImport::factory()->create(['label_id' => $this->label->id, 'status' => 'pending']);

    $this->actingAs($this->admin)->get(route('data-imports.show', $old))->assertInertia(fn (Assert $page) => $page->where('import.stalled', true));
    $this->get(route('data-imports.show', $new))->assertInertia(fn (Assert $page) => $page->where('import.stalled', false));
});

test('a held transaction keeps having no paid date when it is edited, and a new one needs a date', function () {
    $held = Transaction::factory()->create(['label_id' => $this->label->id, 'paid_timestamp' => null]);
    $payload = ['type' => 'income', 'timestamp' => '2026-02-01', 'paid_timestamp' => null, 'total' => '100', 'currency' => 'EUR'];

    $this->actingAs($this->admin)->put(route('transactions.update', $held->id), $payload)->assertSessionHasNoErrors();

    expect($held->refresh()->paid_timestamp)->toBeNull();

    $this->post(route('transactions.store'), $payload)->assertSessionHasErrors('paid_timestamp');
});
