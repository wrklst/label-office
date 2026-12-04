<?php

namespace App\Console\Commands;

use App\Services\Api\ApiReference;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('royalties:api-reference')]
#[Description('Write the reference of the API in the handbook anew from the routes and their forms')]
class WriteApiReference extends Command
{
    /** Where the reference is kept: an article of the handbook like any other. */
    public const string PATH = 'docs/54-api-reference.md';

    /**
     * The reference is read from the application, so it is written by
     * the application: run this after an action was added, removed or
     * changed, and commit the result. A test fails while it is out of date.
     */
    public function handle(): int
    {
        file_put_contents(base_path(self::PATH), ApiReference::markdown());

        $this->line(ApiReference::endpoints()->count().' endpoints written to '.self::PATH.'.');

        return self::SUCCESS;
    }
}
