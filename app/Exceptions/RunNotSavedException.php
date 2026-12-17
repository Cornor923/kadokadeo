<?php

namespace App\Exceptions;

use RuntimeException;

// what the game sent could not be saved (App\Services\RunOutcome::finish): the fault of the client, the cause is the
// previous exception. Nothing was saved, the run can be sent again
class RunNotSavedException extends RuntimeException
{
    public function __construct(\Throwable $cause)
    {
        parent::__construct($cause->getMessage(), 0, $cause);
    }
}
