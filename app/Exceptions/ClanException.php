<?php

namespace App\Exceptions;

use App\Enums\ClanClosedReason;
use Illuminate\Http\JsonResponse;
use RuntimeException;

// a rule of the clans not respected (App\Services\ClanService): its message is shown to the player
class ClanException extends RuntimeException
{
    public readonly ?ClanClosedReason $reason;

    public function __construct(string $message = '', ?ClanClosedReason $reason = null)
    {
        parent::__construct($message);
        $this->reason = $reason;
    }

    public static function closedBackToMissions(ClanClosedReason $reason): self
    {
        return new self(__('server.clans.runs.closed_back_to_missions', ['reason' => $reason->label()]), $reason);
    }

    public static function closedBackToClan(ClanClosedReason $reason): self
    {
        return new self(__('server.clans.runs.closed_back_to_clan', ['reason' => $reason->label()]), $reason);
    }

    // a rule of the game, not an error to log
    public function report(): void {}

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            ...($this->reason ? ['reason' => $this->reason->value] : []),
        ], 422);
    }
}
