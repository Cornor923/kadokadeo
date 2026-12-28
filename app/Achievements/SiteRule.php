<?php

namespace App\Achievements;

use App\Enums\AchievementCategory;
use App\Models\Game;
use App\Models\Run;
use App\Models\User;
use App\Models\UserAchievementProgress;
use Illuminate\Database\Query\Builder;

// A rule of an achievement of the site (without a game): in how many different games the player did something, whatever the
// period. The games counted are kept in the state of the progress ([game id => 1]) and the ones of the history are added to
// them: a history deleted since (« Réinitialiser ligues et points Kado », the scores of a banned player) takes nothing back.
abstract class SiteRule implements AchievementRule
{
    // what the players did, whoever they are: rows with a user_id and a game_id
    abstract public function history(): Builder;

    public function category(): AchievementCategory
    {
        return AchievementCategory::GLOBAL;
    }

    public function gameKey(): ?string
    {
        return null;
    }

    final public function evaluate(object $event, UserAchievementProgress $progress): AchievementRuleResult
    {
        return $event instanceof AchievementEventPayload
            ? $this->count($event->user(), $progress, $event->game())
            : AchievementRuleResult::unchanged($progress->current_value);
    }

    // $newGame: the only game that may be new. Counted already (most of the runs), the history is not read
    public function count(User $user, UserAchievementProgress $progress, ?Game $newGame = null): AchievementRuleResult
    {
        $games = $progress->state ?? [];
        if ($newGame === null || !isset($games[$newGame->id])) {
            $games += array_fill_keys($this->history()->where('user_id', $user->id)->distinct()->pluck('game_id')->all(), 1);
            ksort($games);
        }

        return AchievementRuleResult::setProgress(count($games), $games);
    }

    // the game of this run, found cheated or deleted, no longer counts (what it gave is already taken back: RunOutcome)
    public function losesGameWith(Run $run): bool
    {
        return false;
    }
}
