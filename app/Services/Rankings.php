<?php

namespace App\Services;

use App\Models\DailyGame;
use App\Models\Game;
use App\Models\League;
use App\Models\LeagueMembership;
use App\Models\Run;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The leaderboards, the records and the promotions of the leagues, read with one rule: a run counts when it is
 * finished with a score, not cheated and not deleted (Run::counted), and the runs are ranked by score, then by the
 * shortest play time, the earliest end, the id (RANKED). A player is ranked by his best run.
 *
 * The promotions of a period are the same for the pages (cached) and for its close. Their cache is forgotten here
 * when a run enters or leaves a leaderboard (runChanged, by RunOutcome).
 */
class Rankings
{
    // the order of the runs in every leaderboard
    private const RANKED = 'score DESC, play_time_seconds ASC, completed_at ASC, id ASC';

    // the columns read by RunResource (without the seed nor the replay: the daily scores are shown during the day)
    private const DAILY_RUN_COLUMNS = ['id', 'user_id', 'game_id', 'daily_game_id', 'score', 'contract_score', 'contract_points', 'play_time_seconds', 'period_id', 'league_id', 'completed_at', 'views_count', 'comments_count', 'is_cheat'];

    // the players of a game ranked by their best run (in a period and a league when given), with their rank_position
    public function leaderboard(Game $game, ?int $periodId = null, ?int $leagueId = null): Builder
    {
        $rankedBestRuns = DB::query()
            ->fromSub($this->bestRunsPerUser($game, $periodId, $leagueId), 'best_runs')
            ->where('best_runs.user_run_rank', 1)
            ->select('best_runs.*')
            ->selectRaw('ROW_NUMBER() OVER (ORDER BY '.$this->ranked('best_runs').') AS rank_position');

        return Run::query()
            ->fromSub($rankedBestRuns, 'runs')
            ->with('user')
            ->select(
                'runs.id',
                'runs.period_id',
                'runs.game_id',
                'runs.user_id',
                'runs.league_id',
                'runs.score',
                'runs.play_time_seconds',
                'runs.rank_position',
                'runs.daily_game_id',
                DB::raw('CASE WHEN runs.replay IS NULL THEN NULL ELSE 1 END as replay')
            )
            ->orderByDesc('runs.score')
            ->orderBy('runs.play_time_seconds')
            ->orderBy('runs.completed_at')
            ->orderBy('runs.id');
    }

    // the players of the leaderboard above a score: those with a run above it, without ranking the runs
    public function playersAbove(Game $game, ?int $periodId, ?int $leagueId, int $score): int
    {
        return Run::query()
            ->counted()
            ->where('game_id', $game->id)
            ->when($periodId, fn ($query) => $query->where('period_id', $periodId))
            ->when($leagueId, fn ($query) => $query->where('league_id', $leagueId))
            ->where('score', '>', $score)
            ->distinct()
            ->count('user_id');
    }

    // the best run of a player (of all the players without $userId: the record of the game), in a period when given
    public function bestRun(Game $game, ?int $userId, ?int $periodId = null): ?Run
    {
        return $game->runs()
            ->withoutReplay()
            ->counted()
            ->when($periodId, fn ($q) => $q->where('period_id', $periodId))
            ->when($userId, fn ($q) => $q->where('user_id', $userId))
            ->orderByRaw(self::RANKED)
            ->first();
    }

    // the record of each game (bestRun of every game at once, with their player and without their replay): one probe of
    // the index (game_id, score) by game. A window on the runs of every game would sort them all
    public function recordsByGame(EloquentCollection $games): Collection
    {
        if ($games->isEmpty()) {
            return collect();
        }
        $bestRunIds = DB::table('games')
            ->whereIn('games.id', $games->modelKeys())
            ->selectSub(fn ($query) => $this->counted($query->from('runs'))
                ->select('runs.id')
                ->whereColumn('runs.game_id', 'games.id')
                ->orderByRaw($this->ranked('runs'))
                ->limit(1), 'best_run_id')
            ->pluck('best_run_id')
            ->filter();

        return Run::query()->withoutReplay()->whereKey($bestRunIds)->with('user')->get()->keyBy('game_id');
    }

    // the best scores of a player on each game, of all time and of a period (bestRun of every game at once):
    // [game_id => ['score' => ?int, 'current_score' => ?int]], read by the index (game_id, user_id)
    public function bestScoresByGame(EloquentCollection $games, int $userId, ?int $periodId): array
    {
        if ($games->isEmpty()) {
            return [];
        }
        $best = fn (?int $periodId) => fn ($query) => $this->counted($query->from('runs'))
            ->selectRaw('MAX(runs.score)')
            ->whereColumn('runs.game_id', 'games.id')
            ->where('runs.user_id', $userId)
            ->when($periodId, fn ($query) => $query->where('runs.period_id', $periodId));

        return DB::table('games')
            ->whereIn('games.id', $games->modelKeys())
            ->select('games.id')
            ->selectSub($best(null), 'score')
            ->when($periodId, fn ($query) => $query->selectSub($best($periodId), 'current_score'))
            ->get()
            ->mapWithKeys(fn ($row) => [$row->id => [
                'score' => $row->score === null ? null : (int) $row->score,
                'current_score' => ($row->current_score ?? null) === null ? null : (int) $row->current_score,
            ]])
            ->all();
    }

    // the best score of a player on a game in each period: [period_id => score]
    public function bestScoresByPeriod(Game $game, int $userId): Collection
    {
        return $game->runs()
            ->counted()
            ->select('period_id')
            ->selectRaw('MAX(score) as score')
            ->where('user_id', $userId)
            ->groupBy('period_id')
            ->pluck('score', 'period_id');
    }

    // the best run of a player on each game of his leagues, with its rank in his league (league_rank)
    public function bestRunsOf(User $user, ?int $periodId = null): Collection
    {
        $userLeagues = LeagueMembership::query()
            ->select('game_id', 'league_id')
            ->where('user_id', $user->id)
            ->when($periodId, fn ($query) => $query->where('period_id', $periodId))
            ->distinct();

        $bestRunsPerUser = Run::query()
            ->withoutReplay()
            ->counted()
            ->selectRaw('ROW_NUMBER() OVER (PARTITION BY runs.game_id, runs.user_id ORDER BY '.$this->ranked('runs').') AS user_best_rank')
            ->joinSub($userLeagues, 'user_leagues', function ($join) {
                $join->on('runs.game_id', '=', 'user_leagues.game_id')
                    ->on('runs.league_id', '=', 'user_leagues.league_id');
            })
            ->when($periodId, fn ($query) => $query->where('runs.period_id', $periodId));

        $rankedBestRuns = DB::query()
            ->fromSub($bestRunsPerUser, 'best_runs')
            ->where('best_runs.user_best_rank', 1)
            ->select('best_runs.*')
            ->selectRaw('ROW_NUMBER() OVER (PARTITION BY best_runs.game_id ORDER BY '.$this->ranked('best_runs').') AS league_rank')
            ->when($periodId, fn ($query) => $query->where('best_runs.period_id', $periodId));

        $rows = DB::query()
            ->fromSub($rankedBestRuns, 'user_best_runs')
            ->select(['user_best_runs.*', 'league_rank'])
            ->where('user_id', $user->id)
            ->orderBy('game_id')
            ->get();

        return Run::hydrate($rows->toArray());
    }

    /**
     * The runs of daily games with their rank_position in their game: the best run of each player. The same rule for
     * the daily scores, the position of a player and the ranking of the period.
     *
     * @param  array<int, int>  $dailyGameIds
     */
    public function rankedDailyRuns(array $dailyGameIds): QueryBuilder
    {
        $bestRunsPerUser = Run::query()
            ->counted()
            ->select(self::DAILY_RUN_COLUMNS)
            ->selectRaw('ROW_NUMBER() OVER (PARTITION BY daily_game_id, user_id ORDER BY '.self::RANKED.') AS user_best_rank')
            ->whereIn('daily_game_id', $dailyGameIds);

        $rankedBestRuns = DB::query()
            ->fromSub($bestRunsPerUser, 'best_runs')
            ->where('best_runs.user_best_rank', 1)
            ->select('best_runs.*')
            ->selectRaw('ROW_NUMBER() OVER (PARTITION BY best_runs.daily_game_id ORDER BY '.$this->ranked('best_runs').') AS rank_position');

        return DB::query()->fromSub($rankedBestRuns, 'ranked');
    }

    public function dailyLeaderboard(DailyGame $game, int $limit = 10): EloquentCollection
    {
        $runs = $this->rankedDailyRuns([$game->id])->orderBy('rank_position')->limit($limit)->get();

        return Run::hydrate($runs->all())->load('user');
    }

    public function dailyPosition(int $dailyGameId, int $userId): ?int
    {
        return $this->rankedDailyRuns([$dailyGameId])->where('user_id', $userId)->value('rank_position');
    }

    /**
     * The promotions of each league of a game in a period if it ended now: [league_id => [required_score,
     * active_players_count, promotion_slots, promoted: [[user_id, run_id, rank_position, score, play_time_seconds]]]],
     * only for the leagues that promote someone. Cached for the pages; the close of the period reads them fresh.
     *
     * A league promotes its first players (League::getPromotionSlots of its players), with the stars it asks for; its
     * only player is not promoted while the next league is empty (leagueOpenAlone).
     */
    public function promotions(Game $game, int $periodId, bool $fresh = false): Collection
    {
        if ($fresh) {
            return $this->computePromotions($game, $periodId);
        }

        return cache()->remember($this->promotionsKey($game->id, $periodId), now()->addMinutes(10), fn () => $this->computePromotions($game, $periodId));
    }

    // nobody played in the league yet during the period: its first player is promoted alone (with the stars), unless the
    // next league is empty too
    public function leagueOpenAlone(Game $game, int $periodId, League $league): bool
    {
        $nextLeague = League::query()->where('level', $league->level + 1)->first();

        return $nextLeague && $league->getPromotionSlots(1) > 0 && $this->hasPlayers($game, $periodId, $nextLeague);
    }

    // a run entered or left the leaderboards of its game in its period: their promotions computed again
    public function runChanged(Run $run): void
    {
        if ($run->period_id) {
            $this->forgetPromotions($run->game_id, $run->period_id);
        }
    }

    public function forgetPromotions(int $gameId, int $periodId): void
    {
        cache()->forget($this->promotionsKey($gameId, $periodId));
    }

    /**
     * The V1 ranking of a period: the 12 best scores of each player, each one brought between 0 and 1500 (scoreV1).
     * Cached by the page, so without the skins of the names (SkinService::dress).
     */
    public function leaderboardV1(?int $periodId): Collection
    {
        $bestScores = collect();
        if ($periodId !== null) {
            $bestScores = Run::query()
                ->counted()
                ->whereHas('game', fn (Builder $query) => $query->where('is_active', true))
                ->where('period_id', $periodId)
                ->select('user_id', 'game_id')
                ->selectRaw('MAX(score) as score')
                ->groupBy('user_id', 'game_id')
                ->get();
        }

        $games = Game::query()
            ->whereIn('id', $bestScores->pluck('game_id')->unique())
            ->get(['id', 'name', 'stars', 'score_rankv1'])
            ->keyBy('id');

        $playerScores = $bestScores->groupBy('user_id')->map(function (Collection $scores) use ($games) {
            return $scores
                ->map(fn ($score) => [
                    'game' => [
                        'id' => (int) $score->game_id,
                        'name' => $games->get($score->game_id)->name ?? '',
                    ],
                    'score' => $this->scoreV1(
                        (int) $score->score,
                        $games->get($score->game_id)->stars ?? [],
                        $games->get($score->game_id)?->score_rankv1,
                    ),
                ])
                ->sort(fn ($left, $right) => $right['score'] <=> $left['score'])
                ->take(12)
                ->values();
        });

        // (the players with a score only)
        return User::query()
            ->whereIn('id', $playerScores->keys())
            ->get(['id', 'etwin_id', 'display_name'])
            ->map(fn (User $user) => [
                'user' => [
                    'etwin_id' => $user->etwin_id,
                    'display_name' => $user->display_name,
                ],
                'score' => $playerScores->get($user->id, collect())->sum('score'),
                'games' => $playerScores->get($user->id, collect())->map(fn ($gameScore) => [
                    'game' => $gameScore['game'],
                    'score' => $gameScore['score'],
                ]),
            ])
            ->filter(fn ($player) => $player['score'] > 0)
            ->sort(fn ($leftPlayer, $rightPlayer) => ($rightPlayer['score'] <=> $leftPlayer['score'])
                ?: strcasecmp($leftPlayer['user']['display_name'], $rightPlayer['user']['display_name']))
            ->values()
            ->map(fn ($player, $index) => ['rank' => $index + 1] + $player);
    }

    // a score brought between 0 and 1500 points V1 by the stars of its game (1000 at the green one, 1500 at score_rankv1);
    // mirrored client-side in resources/js/pages/competition/index.vue (scoreOn1500) for the interactive calculator
    public function scoreV1(int $score, array $thresholds, ?int $scoreRankV1 = null): int
    {
        if (count($thresholds) < 3) {
            return 0;
        }

        [$green, $orange, $red] = array_map('floatval', array_slice($thresholds, 0, 3));

        if ($green <= 0 || $orange <= $green || $red <= $orange || $scoreRankV1 === null || $scoreRankV1 <= $red || $score <= 0) {
            return 0;
        }

        if ($score <= $green) {
            $points = ($score / $green) * 1000;
        } elseif ($score <= $orange) {
            $points = 1000 + (($score - $green) / ($orange - $green)) * 100;
        } elseif ($score <= $red) {
            $points = 1100 + (($score - $orange) / ($red - $orange)) * 50;
        } else {
            $points = 1150 + (($score - $red) / ($scoreRankV1 - $red)) * 350;
        }

        return (int) round(min($points, 1500));
    }

    private function computePromotions(Game $game, int $periodId): Collection
    {
        $bestRuns = Run::query()
            ->counted()
            ->select('runs.*')
            ->selectRaw('ROW_NUMBER() OVER (PARTITION BY runs.league_id, runs.user_id ORDER BY '.$this->ranked('runs').') AS user_best_rank')
            ->where('runs.game_id', $game->id)
            ->where('runs.period_id', $periodId)
            ->whereNotNull('runs.league_id');

        $rankedRuns = DB::query()
            ->fromSub($bestRuns, 'best_runs')
            ->where('best_runs.user_best_rank', 1)
            ->select('best_runs.*')
            ->selectRaw('ROW_NUMBER() OVER (PARTITION BY best_runs.league_id ORDER BY '.$this->ranked('best_runs').') AS league_rank')
            ->selectRaw('COUNT(*) OVER (PARTITION BY best_runs.league_id) AS active_players_count');

        $leagues = League::query()->get();
        $leaguesByLevel = $leagues->keyBy('level');
        $leagues = $leagues->keyBy('id');

        return DB::query()
            ->fromSub($rankedRuns, 'ranked_runs')
            ->select(['ranked_runs.league_id', 'ranked_runs.user_id', 'ranked_runs.id', 'ranked_runs.score', 'ranked_runs.play_time_seconds', 'ranked_runs.league_rank', 'ranked_runs.active_players_count'])
            ->orderBy('ranked_runs.league_rank')
            ->get()
            ->groupBy('league_id')
            ->map(function (Collection $rows, int $leagueId) use ($game, $periodId, $leagues, $leaguesByLevel) {
                $league = $leagues->get($leagueId);
                $nextLeague = $league ? $leaguesByLevel->get($league->level + 1) : null;
                if (!$nextLeague) {
                    return null;
                }

                $activePlayersCount = (int) $rows->first()->active_players_count;
                $promotionSlots = $league->getPromotionSlots($activePlayersCount);
                if ($promotionSlots <= 0) {
                    return null;
                }

                $firstRows = $rows->filter(fn ($row) => (int) $row->league_rank <= $promotionSlots);
                $aloneWithEmptyNextLeague = $activePlayersCount === 1 && !$this->hasPlayers($game, $periodId, $nextLeague);
                $promoted = $aloneWithEmptyNextLeague ? [] : $firstRows
                    ->filter(fn ($row) => is_null($league->promotion_min_stars) || $game->getStarFromScore((int) $row->score) >= $league->promotion_min_stars)
                    ->map(fn ($row) => [
                        'user_id' => (int) $row->user_id,
                        'run_id' => (string) $row->id,
                        'rank_position' => (int) $row->league_rank,
                        'score' => (int) $row->score,
                        'play_time_seconds' => $row->play_time_seconds === null ? null : (int) $row->play_time_seconds,
                    ])
                    ->values()
                    ->all();

                return [
                    'required_score' => (int) $firstRows->firstWhere('league_rank', $promotionSlots)->score,
                    'active_players_count' => $activePlayersCount,
                    'promotion_slots' => $promotionSlots,
                    'promoted' => $promoted,
                ];
            })
            ->filter();
    }

    private function hasPlayers(Game $game, int $periodId, League $league): bool
    {
        return LeagueMembership::query()->where('game_id', $game->id)->where('period_id', $periodId)->where('league_id', $league->id)->exists();
    }

    private function promotionsKey(int $gameId, int $periodId): string
    {
        return "promotions_{$gameId}_{$periodId}";
    }

    private function bestRunsPerUser(Game $game, ?int $periodId = null, ?int $leagueId = null): Builder
    {
        return Run::query()
            ->counted()
            ->select('runs.*')
            ->selectRaw('ROW_NUMBER() OVER (PARTITION BY runs.user_id ORDER BY '.$this->ranked('runs').') AS user_run_rank')
            ->where('runs.game_id', $game->id)
            ->when($periodId, fn ($query) => $query->where('runs.period_id', $periodId))
            ->when($leagueId, fn ($query) => $query->where('runs.league_id', $leagueId));
    }

    // a run that counts, on the table itself (Run::counted for the model)
    private function counted(QueryBuilder $query): QueryBuilder
    {
        return $query->whereNotNull('runs.score')->where('runs.is_cheat', false)->whereNull('runs.deleted_at');
    }

    private function ranked(string $table): string
    {
        return "{$table}.score DESC, {$table}.play_time_seconds ASC, {$table}.completed_at ASC, {$table}.id ASC";
    }
}
