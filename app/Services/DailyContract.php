<?php

namespace App\Services;

use App\Models\Game;
use App\Settings\SiteSettings;

// the contract of the daily game: a difficulty in stars (ClanMissionPaliers::scoreAt) drawn from the orange star (2) to the
// "Score 1500" of the game (4), or to its red star (3) without one. The hard ones are rarer (exponential of slope `lambda`,
// cut at both ends), and pay more: the Kado points are the maximum ** (t ** exponent), t going from 0 at the orange star to
// 1 at the "Score 1500". The draw is given (0 to 1): nothing is random here. The preview of the admin
// (resources/views/filament/daily-contract-preview.blade.php) draws the same curves in the browser: change both.
final class DailyContract
{
    private const ORANGE = 2;

    private const RED = 3;

    private const SCORE_1500 = 4;

    public function __construct(
        private readonly float $lambda,
        private readonly float $kadoExponent,
        private readonly int $kadoMin,
        private readonly int $kadoMax,
    ) {}

    public static function fromSettings(SiteSettings $settings): self
    {
        return new self(
            lambda: $settings->daily_contract_lambda,
            kadoExponent: $settings->daily_contract_kado_exponent,
            kadoMin: $settings->daily_contract_kado_min,
            kadoMax: $settings->daily_contract_kado_max,
        );
    }

    /**
     * The contract of a game for a draw from 0 (the easiest) to 1 (the hardest).
     *
     * @return array{int, int} the score to reach and its Kado points
     */
    public function draw(Game $game, float $draw): array
    {
        $difficulty = $this->difficultyAt($draw, self::topDifficulty($game));

        return [(int) round(self::scoreAt($game, $difficulty)), $this->points($difficulty)];
    }

    // the difficulty under which a share $draw of the contracts are, when they go up to $top
    public function difficultyAt(float $draw, float $top): float
    {
        $range = $top - self::ORANGE;
        // (almost) no slope: every difficulty is as likely, and the formula below would divide by 0
        $above = $this->lambda < 1e-9
            ? $draw * $range
            : -log1p($draw * expm1(-$this->lambda * $range)) / $this->lambda;

        return self::ORANGE + max(0, min($range, $above));
    }

    public function points(float $difficulty): int
    {
        $share = ($difficulty - self::ORANGE) / (self::SCORE_1500 - self::ORANGE);
        $points = (int) round($this->kadoMax ** ($share ** $this->kadoExponent));

        return min($this->kadoMax, max($this->kadoMin, $points));
    }

    // the red star when nothing is above it (no "Score 1500", or one that is not higher)
    private static function topDifficulty(Game $game): int
    {
        return self::scoreAt($game, self::SCORE_1500) > self::scoreAt($game, self::RED) ? self::SCORE_1500 : self::RED;
    }

    private static function scoreAt(Game $game, float $difficulty): float
    {
        return ClanMissionPaliers::scoreAt($game->stars ?? [], $game->score_rankv1, $difficulty);
    }
}
