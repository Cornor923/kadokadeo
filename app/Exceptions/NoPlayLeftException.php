<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

// no « partie » left to start a run (App\Services\PlayRights::charge): its message is shown in the game
class NoPlayLeftException extends RuntimeException
{
    // a rule of the game, not an error to log
    public function report(): void {}

    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage()], 403);
    }
}
