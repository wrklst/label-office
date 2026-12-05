<?php

use App\Models\Label;
use App\Models\LinkPage;
use App\Models\Release;

test('a limit counts the requests to its own route, not those to every other limited route', function () {
    $label = Label::factory()->create();
    $page = LinkPage::factory()->create(['label_id' => $label->id, 'release_id' => Release::factory()->create(['label_id' => $label->id])->id]);

    // Seven visits to a public page, which takes three hundred a minute.
    foreach (range(1, 7) as $visit) {
        $this->get(route('link-pages.show', $page->code))->assertOk();
    }

    // Registering an app takes six a minute. The visits are none of them: it is refused for what it lacks, not for being one too many.
    $this->postJson('/oauth/register', [])->assertStatus(400);

    foreach (range(1, 5) as $attempt) {
        $this->postJson('/oauth/register', [])->assertStatus(400);
    }

    $this->postJson('/oauth/register', [])->assertTooManyRequests();
    $this->get(route('link-pages.show', $page->code))->assertOk();
});
