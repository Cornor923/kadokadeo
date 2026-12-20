<?php

namespace App\Exceptions;

use App\Enums\ProgressResult;
use RuntimeException;

// a pass of App\Services\ProgressSender that cannot go on: the next one starts again from what is left
class ProgressSendingStopped extends RuntimeException
{
    /** @param  list<string>  $details */
    public function __construct(public readonly ProgressResult $result, string $error = '', public readonly array $details = [])
    {
        parent::__construct($error);
    }
}
