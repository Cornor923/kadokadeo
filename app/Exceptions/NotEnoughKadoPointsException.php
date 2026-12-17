<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

// a purchase above the Kado points of the player (App\Services\KadoLedger::spend): nothing was taken. The caller turns
// it into the message of its page; one it does not catch is shown as it is
class NotEnoughKadoPointsException extends RuntimeException
{
    public function __construct(public readonly int $price, public readonly int $balance)
    {
        parent::__construct(__('server.kado_points.not_enough', ['price' => $price, 'balance' => $balance]));
    }

    // a rule of the shop, not an error to log
    public function report(): void {}

    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage()], 422);
    }
}
