<?php

namespace App\Services;

use App\Models\DailyGame;
use App\Models\Game;
use App\Settings\SiteSettings;
use Illuminate\Support\Facades\Artisan;

class GameService
{
    public function __construct() {}

    public function getMaxStarsCount(): int
    {
        return cache()->remember('max_stars', now()->addDay(), function () {
            return Game::where('is_active', true)->count() * 3;
        });
    }

    /**
     * Draws a contract for the daily game.
     *
     * @return array{int, int} the score to reach and its Kado points
     */
    public function getContract(Game $game): array
    {
        return DailyContract::fromSettings(app(SiteSettings::class))->draw($game, randomNumber());
    }

    public function generateSeed(): string
    {
        return bin2hex(random_bytes(16)); // 32 characters long
    }

    public function getDailyGame(): ?DailyGame
    {
        $dg = DailyGame::where('day', today())->first();
        if (!$dg) {
            Artisan::call('kado:prepare-daily-game');
            $dg = DailyGame::where('day', today())->first();
        }

        return $dg;
    }
}
