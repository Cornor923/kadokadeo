<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

// a skin not bought or not worn (App\Services\SkinService): its message is shown to the player
class SkinException extends RuntimeException
{
    // a rule, not an error to log
    public function report(): void {}

    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage()], 422);
    }
}
