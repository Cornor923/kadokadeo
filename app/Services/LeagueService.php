<?php

namespace App\Services;

use App\Achievements\Events\LeagueChanged;
use App\Enums\KadoPointReason;
use App\Models\Game;
use App\Models\League;
use App\Models\LeagueMembership;
use App\Models\LeaguePromotion;
use App\Models\Period;
use App\Models\Run;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class LeagueService
{
    public function __construct(private readonly Rankings $rankings, private readonly AchievementService $achievementService) {}

    public function getBeginnerLeague(): League
    {
        return League::query()->where('level', 1)->firstOrFail();
    }

    public function getParadiseLeague(): League
    {
        return League::query()->where('level', 5)->firstOrFail();
    }

    public function getCurrentLeagueFor(User $user, Game $game, Period $period): League
    {
        $membership = LeagueMembership::query()
            ->with('league')
            ->where('user_id', $user->id)
            ->where('game_id', $game->id)
            ->where('period_id', $period->id)
            ->first();

        if ($membership?->league) {
            return $membership->league;
        }

        $latestMembership = LeagueMembership::query()
            ->with('league')
            ->where('user_id', $user->id)
            ->where('game_id', $game->id)
            ->where('period_id', '<', $period->id)
            ->orderByDesc('period_id')
            ->first();

        return $latestMembership?->league ?? $this->getBeginnerLeague();
    }

    // getCurrentLeagueFor of every game at once: [game_id => League]
    public function getCurrentLeaguesForGames(User $user, EloquentCollection $games, Period $period): array
    {
        $memberships = LeagueMembership::query()
            ->with('league')
            ->where('user_id', $user->id)
            ->whereIn('game_id', $games->modelKeys())
            ->where('period_id', '<=', $period->id)
            ->orderByDesc('period_id')
            ->get();
        $current = $memberships->where('period_id', $period->id)->keyBy('game_id');
        // (the latest one before the period, whatever its league: like getCurrentLeagueFor)
        $latest = $memberships->where('period_id', '<', $period->id)->unique('game_id')->keyBy('game_id');
        // (read once, for the games never played)
        $beginner = null;
        $leagues = [];
        foreach ($games as $game) {
            $leagues[$game->id] = $current->get($game->id)?->league
                ?? $latest->get($game->id)?->league
                ?? ($beginner ??= $this->getBeginnerLeague());
        }

        return $leagues;
    }

    public function getCurrentLeagues(User $user, ?int $periodId = null): array
    {
        $memberships = LeagueMembership::query()
            ->with('league')
            ->where('user_id', $user->id)
            ->when($periodId, fn ($query) => $query->where('period_id', $periodId))
            ->get();

        $leaguesByGame = [];
        foreach ($memberships as $membership) {
            if ($membership->league) {
                $leaguesByGame[$membership->game_id] = $membership->league;
            }
        }

        return $leaguesByGame;
    }

    public function resolveMembership(User $user, Game $game, Period $period): LeagueMembership
    {
        $league = $this->getCurrentLeagueFor($user, $game, $period);

        return $this->storeHighestMembership($user->id, $game->id, $period->id, $league);
    }

    /**
     * Games where the user would be promoted if the period ended now (Rankings::promotions, cached, of each game the
     * user played during the period).
     *
     * @param  Collection<int, Game>|null  $games  games already loaded (the others are ignored)
     * @return int[]
     */
    public function getPromotionGameIds(User $user, int $periodId, ?Collection $games = null): array
    {
        $playedGameIds = LeagueMembership::query()->where('user_id', $user->id)->where('period_id', $periodId)->pluck('game_id');
        if ($playedGameIds->isEmpty()) {
            return [];
        }

        $games = $games
            ? $games->whereIn('id', $playedGameIds)
            : Game::query()->whereIn('id', $playedGameIds)->get();

        return $games
            ->filter(fn (Game $game) => $this->rankings->promotions($game, $periodId)
                ->contains(fn (array $league) => collect($league['promoted'])->contains('user_id', $user->id)))
            ->pluck('id')
            ->values()
            ->all();
    }

    // everybody back in the beginner league during $current (« Réinitialiser ligues et points Kado »): the leagues of
    // every period and their promotions deleted
    public function resetToBeginner(Period $current): void
    {
        LeaguePromotion::query()->delete();
        LeagueMembership::query()->delete();
        $this->putPeriodInBeginnerLeague($current);
        // a run started during the reset read the leagues of before (and may have written its membership): done again
        // once committed, which also forgets the promotions a page cached meanwhile from the leagues of before
        DB::afterCommit(fn () => $this->putPeriodInBeginnerLeague($current));
    }

    // the runs of the period (the ones still played and the deleted ones too) ranked in the beginner league, with a
    // membership for each game played (Rankings reads them); the other players fall back to the beginner league. Done
    // again, it changes nothing more
    private function putPeriodInBeginnerLeague(Period $current): void
    {
        $beginner = $this->getBeginnerLeague();
        $now = now();
        // (toBase: their updated_at stays)
        $periodRuns = fn () => Run::query()->withTrashed()->where('period_id', $current->id)->toBase();

        LeagueMembership::query()->where('period_id', $current->id)->update(['league_id' => $beginner->id]);
        $periodRuns()->update(['league_id' => $beginner->id]);
        $periodRuns()
            ->select('user_id', 'game_id')
            ->distinct()
            ->orderBy('user_id')
            ->orderBy('game_id')
            ->chunk(1000, function ($played) use ($current, $beginner, $now) {
                LeagueMembership::query()->insertOrIgnore($played->map(fn ($row) => [
                    'user_id' => $row->user_id,
                    'period_id' => $current->id,
                    'game_id' => $row->game_id,
                    'league_id' => $beginner->id,
                    'created_at' => $now,
                    'updated_at' => $now,
                ])->all());
            });

        foreach ($periodRuns()->distinct()->pluck('game_id') as $gameId) {
            $this->rankings->forgetPromotions($gameId, $current->id);
        }
    }

    public function closePeriod(Period $period, Period $nextPeriod): void
    {
        DB::transaction(function () use ($period, $nextPeriod) {
            $this->carryMembershipsToNextPeriod($period, $nextPeriod);
            $this->promoteEligiblePlayers($period, $nextPeriod);
        });
    }

    // the next period was just created in the transaction of the close (PrepareNewPeriod) and the runs started meanwhile
    // are outside of any period: it has no membership yet, they are inserted by batches. One createOrFirst by membership
    // (storeHighestMembership) made a savepoint each, and PostgreSQL keeps a lock by savepoint until the end of the
    // transaction: 14 000 memberships filled its lock table (out of shared memory, max_locks_per_transaction)
    private function carryMembershipsToNextPeriod(Period $period, Period $nextPeriod): void
    {
        $now = now();

        LeagueMembership::query()
            ->toBase()
            ->select('id', 'user_id', 'game_id', 'league_id')
            ->where('period_id', $period->id)
            ->whereIn('league_id', League::query()->select('id'))
            ->chunkById(1000, function ($memberships) use ($nextPeriod, $now) {
                LeagueMembership::query()->insertOrIgnore($memberships->map(fn ($membership) => [
                    'user_id' => $membership->user_id,
                    'period_id' => $nextPeriod->id,
                    'game_id' => $membership->game_id,
                    'league_id' => $membership->league_id,
                    'created_at' => $now,
                    'updated_at' => $now,
                ])->all());
            });
    }

    // the promotions the pages showed (Rankings::promotions), read again at the close
    private function promoteEligiblePlayers(Period $period, Period $nextPeriod): void
    {
        $leagues = League::query()->get()->keyBy('id');
        $leaguesByLevel = $leagues->keyBy('level');

        foreach (Game::query()->get() as $game) {
            $promotions = $this->rankings->promotions($game, $period->id, fresh: true)->sortBy(fn (array $promotions, int $leagueId) => $leagues->get($leagueId)->level);
            foreach ($promotions as $leagueId => $leaguePromotions) {
                $league = $leagues->get($leagueId);
                $nextLeague = $leaguesByLevel->get($league->level + 1);
                foreach ($leaguePromotions['promoted'] as $promoted) {
                    $promotion = $this->createPromotion($period, $nextPeriod, $game, $league, $nextLeague, $promoted, $leaguePromotions);

                    $this->storeHighestMembership($promoted['user_id'], $game->id, $nextPeriod->id, $nextLeague);
                    $this->rewardPromotion($promotion);
                    $this->achievementService->handleLeagueChanged(new LeagueChanged(
                        user: $promotion->user,
                        game: $game,
                        period: $nextPeriod,
                        fromLeague: $league,
                        toLeague: $nextLeague,
                        promotion: $promotion,
                    ));
                }
            }
        }
    }

    // only the close creates the promotions (unique on period, game, user): no firstOrCreate, it makes a savepoint
    // (createOrFirst) kept with its lock until the end of the transaction of the close
    private function createPromotion(Period $period, Period $nextPeriod, Game $game, League $fromLeague, League $toLeague, array $promoted, array $leaguePromotions): LeaguePromotion
    {
        $attributes = [
            'period_id' => $period->id,
            'game_id' => $game->id,
            'user_id' => $promoted['user_id'],
        ];

        return LeaguePromotion::query()->where($attributes)->first() ?? LeaguePromotion::query()->create([
            ...$attributes,
            'next_period_id' => $nextPeriod->id,
            'from_league_id' => $fromLeague->id,
            'to_league_id' => $toLeague->id,
            'run_id' => $promoted['run_id'],
            'rank_position' => $promoted['rank_position'],
            'score' => $promoted['score'],
            'play_time_seconds' => $promoted['play_time_seconds'],
            'promotion_slots' => $leaguePromotions['promotion_slots'],
            'active_players_count' => $leaguePromotions['active_players_count'],
            'promotion_reward' => $fromLeague->promotion_reward ?? 0,
        ]);
    }

    private function rewardPromotion(LeaguePromotion $promotion): void
    {
        if ($promotion->user_point_id || $promotion->promotion_reward <= 0) {
            return;
        }

        $userPoint = app(KadoLedger::class)->credit($promotion->user_id, $promotion->promotion_reward, KadoPointReason::LEAGUE_PROMOTION, $promotion, $promotion->period_id);

        $promotion->user_point_id = $userPoint->id;
        $promotion->save();
    }

    private function storeHighestMembership(int $userId, int $gameId, int $periodId, League $league): LeagueMembership
    {
        $attributes = [
            'user_id' => $userId,
            'period_id' => $periodId,
            'game_id' => $gameId,
        ];

        // created by a concurrent request (two runs started at once, or the period close) between the read and the insert:
        // createOrFirst reads it again instead of failing on the unique key (in a savepoint inside a transaction)
        $membership = LeagueMembership::query()->where($attributes)->first()
            ?? LeagueMembership::query()->createOrFirst($attributes, ['league_id' => $league->id]);

        if ($membership->wasRecentlyCreated) {
            return $membership;
        }

        $currentLeagueLevel = League::query()->whereKey($membership->league_id)->value('level') ?? 0;
        if ($league->level > $currentLeagueLevel) {
            $membership->league_id = $league->id;
            $membership->save();
        }

        return $membership;
    }
}
