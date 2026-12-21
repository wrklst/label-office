<?php

namespace App\Services\Catalog;

use App\Models\Track;
use Illuminate\Database\Eloquent\Collection;

/**
 * What a metadata sheet is about: an agreement, or one track of a
 * release intake.
 */
interface SheetSubject
{
    /**
     * The tracks the sheet names, every one of them and no other.
     *
     * @return Collection<int, Track>
     */
    public function sheetTracks(): Collection;

    /**
     * The name the confirmed sheet is kept under.
     */
    public function sheetName(): string;
}
