<?php

namespace App\Jobs;

use App\Models\AirplayList;
use App\Services\Airplay\ListScan;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Reads one list of a collecting society for every track of every
 * label. A list that could not be read says why and is tried again with
 * the next run.
 */
class ReadAirplayList implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    /** A list of 400 MB is fetched and read in a few minutes; this stays below Horizon's worker timeout. */
    public int $timeout = 660;

    public int $uniqueFor = 900;

    public function __construct(public int $listId, public bool $force = false) {}

    public function uniqueId(): string
    {
        return (string) $this->listId;
    }

    public function handle(ListScan $scan): void
    {
        $list = AirplayList::query()->find($this->listId);

        if ($list !== null) {
            $scan->read($list, $this->force);
        }
    }

    public function failed(?Throwable $exception): void
    {
        AirplayList::query()->whereKey($this->listId)->update(['error' => mb_substr($exception?->getMessage() ?? 'Reading the list stopped unexpectedly.', 0, 500)]);
    }
}
