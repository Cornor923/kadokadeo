<?php

namespace App\Services;

use App\Enums\KadoPointReason;
use App\Models\ClanMemberStat;
use App\Models\DailyRankingResult;
use App\Models\LeaguePromotion;
use App\Models\Period;
use App\Models\PoidsPlumeResult;
use App\Models\User;
use App\Models\UserPoint;
use App\Models\UserStar;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;

/**
 * The summary of a finished period for a player (the tab « dernière période » of the profile): the Kado points it
 * brought at its close (the ranking of their clan, the promotions in the leagues, the feathers, the daily game), what
 * its stars brought during the period (paid at the end of each run, RunOutcome), its stars, and their ranking in each game.
 */
class PeriodSummaryService
{
    public function __construct(private readonly Rankings $rankings) {}

    // the finished periods: their end is past (the current one, still played, has no summary yet)
    public function finishedPeriods()
    {
        return Period::query()->where('end_at', '<', now());
    }

    public function lastFinishedPeriod(): ?Period
    {
        return $this->finishedPeriods()->orderByDesc('end_at')->first();
    }

    public function isFinished(Period $period): bool
    {
        return $period->isOver();
    }

    public function summary(User $user, Period $period): array
    {
        // (a player who changed clan during the period has a line in each: the clan shown is the one that paid most)
        $clanStats = ClanMemberStat::query()
            ->with('clan:id,name')
            ->where('user_id', $user->id)
            ->where('period_id', $period->id)
            ->get();
        $clanStat = $clanStats->sortByDesc('reward')->first();
        $promotions = LeaguePromotion::query()
            ->with('game:id,name')
            ->where('user_id', $user->id)
            ->where('period_id', $period->id)
            ->orderByDesc('promotion_reward')
            ->get();
        $feathers = PoidsPlumeResult::query()
            ->where('user_id', $user->id)
            ->where('period_id', $period->id)
            ->first();
        $dailyRanking = DailyRankingResult::query()
            ->where('user_id', $user->id)
            ->where('period_id', $period->id)
            ->first();
        // (what was taken back with a run found cheated or deleted is not counted)
        $starsReward = (int) UserPoint::query()
            ->where('user_id', $user->id)
            ->where('period_id', $period->id)
            ->whereIn('reason', [KadoPointReason::STAR_REWARD->value, KadoPointReason::STAR_REWARD_TAKEN_BACK->value])
            ->sum('delta');
        $stars = UserStar::query()
            ->where('user_id', $user->id)
            ->where('period_id', $period->id)
            ->first();

        $clanReward = (int) $clanStats->sum('reward') ?: null;
        $promotionsReward = (int) $promotions->sum('promotion_reward');
        $feathersReward = $feathers?->reward ?: null;
        $dailyRankingReward = $dailyRanking?->reward ?: null;
        $starsReward = $starsReward > 0 ? $starsReward : null;

        $rankings = EloquentCollection::make($this->rankings->bestRunsOf($user, $period->id))->load('game');

        return [
            'period' => [
                'id' => $period->id,
                'start_at' => $period->start_at,
                'end_at' => $period->end_at,
            ],
            // the finished periods around it, for the buttons « période précédente / suivante »
            'previous_period_id' => $this->finishedPeriods()->where('end_at', '<', $period->end_at)->orderByDesc('end_at')->value('id'),
            'next_period_id' => $this->finishedPeriods()->where('end_at', '>', $period->end_at)->orderBy('end_at')->value('id'),
            'clan' => $clanStat ? ['id' => $clanStat->clan?->id, 'name' => $clanStat->clan?->name, 'reward' => $clanReward] : null,
            'promotions' => $promotions->map(fn (LeaguePromotion $promotion) => [
                'game' => ['id' => $promotion->game->id, 'name' => $promotion->game->name],
                'rank_position' => $promotion->rank_position,
                'from_league_id' => $promotion->from_league_id,
                'to_league_id' => $promotion->to_league_id,
                'score' => $promotion->score,
                'reward' => $promotion->promotion_reward,
            ])->values(),
            'promotions_reward' => $promotionsReward ?: null,
            'feathers' => $feathers ? ['count' => $feathers->feathers_count, 'reward' => $feathersReward] : null,
            'daily_ranking' => $dailyRanking ? ['rank' => $dailyRanking->rank_position, 'points' => $dailyRanking->points, 'reward' => $dailyRankingReward] : null,
            'stars_reward' => $starsReward,
            // the games of the period by their best star (the counters of user_stars are cumulated)
            'stars' => $stars?->byBestStar() ?? ['green' => 0, 'orange' => 0, 'red' => 0, 'purple' => 0],
            'total' => ($clanReward ?? 0) + $promotionsReward + ($feathersReward ?? 0) + ($dailyRankingReward ?? 0) + ($starsReward ?? 0),
            'rankings' => $rankings->values(),
        ];
    }
}
