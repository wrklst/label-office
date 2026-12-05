<?php

namespace App\Jobs;

use App\Models\AirplayList;
use App\Services\Airplay\ListScan;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use PDOException;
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

    /**
     * The lists are shown to the admins of every label. What the database
     * says when it refuses a statement quotes the statement with its
     * values, the titles and numbers of one label's records among them,
     * so that is never kept as the reason; it is in the log.
     */
    public function failed(?Throwable $exception): void
    {
        $reason = $exception === null || $exception instanceof PDOException ? 'Reading the list stopped unexpectedly.' : $exception->getMessage();

        AirplayList::query()->whereKey($this->listId)->update(['error' => mb_substr($reason, 0, 500)]);
    }
}
