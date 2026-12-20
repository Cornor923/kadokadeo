<?php

namespace App\Achievements\Rules\Site;

use App\Achievements\Events\GameRunCompleted;
use App\Achievements\SiteRule;
use App\Models\Run;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

// the games where the player had a star of this colour (game_period_stars, written before the achievements: RunOutcome), a
// better one counts too
abstract class StarsRule extends SiteRule
{
    protected const STAR = 0;

    public function history(): Builder
    {
        return DB::table('game_period_stars')->where('star', '>=', static::STAR);
    }

    public function supports(object $event): bool
    {
        return $event instanceof GameRunCompleted && $this->isReachedBy($event->run);
    }

    public function losesGameWith(Run $run): bool
    {
        return $this->isReachedBy($run)
            && !$this->history()->where('user_id', $run->user_id)->where('game_id', $run->game_id)->exists();
    }

    private function isReachedBy(Run $run): bool
    {
        return $run->game->getStarFromScore((int) $run->score) >= static::STAR;
    }
}
