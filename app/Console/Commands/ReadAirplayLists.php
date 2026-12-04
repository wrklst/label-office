<?php

namespace App\Console\Commands;

use App\Jobs\ReadAirplayList;
use App\Models\AirplayList;
use App\Services\Airplay\ListScan;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('royalties:read-airplay-lists
    {--force : Fetch and read every list again, also one that has not changed since it was read}')]
#[Description('Queue a reading of the lists collecting societies publish of plays and works they could not pay out')]
class ReadAirplayLists extends Command
{
    public function handle(ListScan $scan): int
    {
        foreach ($scan->discover() as $society) {
            $this->warn("{$society}: no list was found on its page. The lists known from before are read.");
        }

        $lists = AirplayList::query()->orderBy('id')->get();
        $lists->each(fn (AirplayList $list) => ReadAirplayList::dispatch($list->id, (bool) $this->option('force')));

        $this->info(trans_choice(':count list queued.|:count lists queued.', $lists->count()));

        return self::SUCCESS;
    }
}
