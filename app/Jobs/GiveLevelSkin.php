<?php

namespace App\Jobs;

use App\Models\AchievementLevel;
use App\Services\SkinService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

// The skin an admin just chose for a level of an achievement, given to the players who had reached it before, with their
// notification. A part of them by job: the only worker also verifies the replays, they go in between. Failed or done
// twice, it goes on where it was (each player once); it stops when the level gives this skin no more.
class GiveLevelSkin implements ShouldQueue
{
    use Queueable;

    public const PLAYERS_BY_JOB = 200;

    public $tries = 3;

    public function __construct(public int $levelId, public string $skin, public int $afterUserId = 0) {}

    public function handle(SkinService $skins): void
    {
        $level = AchievementLevel::query()->find($this->levelId);
        if ($level?->skin !== $this->skin) {
            return;
        }

        $lastUserId = $skins->giveToReceivers($level, $this->skin, $this->afterUserId, self::PLAYERS_BY_JOB);
        if ($lastUserId !== null) {
            self::dispatch($this->levelId, $this->skin, $lastUserId);
        }
    }
}
