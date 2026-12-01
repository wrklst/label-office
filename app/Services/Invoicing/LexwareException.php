<?php

namespace App\Services\Invoicing;

use Exception;

/**
 * A failed Lexware Office call. The message is written for the user and never contains the API key.
 * `$mayHaveSucceeded` marks a call Lexware may still have carried out, such as a draft that timed out.
 */
class LexwareException extends Exception
{
    public function __construct(string $message, public readonly bool $mayHaveSucceeded = false)
    {
        parent::__construct($message);
    }
}
