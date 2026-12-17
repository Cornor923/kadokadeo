<?php

namespace App\Exceptions;

use RuntimeException;

// a purchase above the Kado points of the player (App\Services\KadoLedger::spend): nothing was taken. The caller turns
// it into the message of its page
class NotEnoughKadoPointsException extends RuntimeException
{
    public function __construct(public readonly int $price, public readonly int $balance)
    {
        parent::__construct("{$price} Kado points needed, {$balance} owned.");
    }

    public function report(): void {}
}
