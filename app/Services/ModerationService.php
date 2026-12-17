<?php

namespace App\Services;

use App\Enums\BanReason;
use App\Enums\KadoPointReason;
use App\Events\GameScoresChanged;
use App\Events\UserCountersChanged;
use App\Models\Period;
use App\Models\Run;
use App\Models\User;
use App\Support\Realtime;
use App\Support\ScoreBoards;
use Closure;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class ModerationService
{
    // the counters of a player the admin adjusts (UserForm shows them read-only)
    public const GAME_COUNTERS = ['kado_games', 'clan_games', 'clan_attack_games'];

    /**
     * Soft-deletes every run of the user (they can be restored from the admin) and removes the stars they earned.
     * Returns the number of deleted runs.
     */
    public function deleteScores(User $user): int
    {
        return $this->deleteScoresAfter($user);
    }

    /**
     * Deletes the scores of the user and bans them: they can no longer log in, and their sessions are refused
     * by App\Http\Middleware\EnsureUserIsNotBanned. Returns the number of deleted runs.
     */
    public function ban(User $user, BanReason $reason): int
    {
        // banned first, in the transaction of the deletion: a run finishing meanwhile (its row locked by
        // RunOutcome::finish) is deleted once it is saved, a run not saved yet is refused (deleted)
        return $this->deleteScoresAfter($user, fn () => $user->update([
            'banned_at' => now(),
            'ban_reason' => $reason,
        ]));
    }

    // the deleted scores are not restored
    public function unban(User $user): void
    {
        $user->update([
            'banned_at' => null,
            'ban_reason' => null,
        ]);
    }

    /**
     * Kado points given (or taken back, below 0 like a cheated run) by an admin: added to the balance of
     * the moment, with a user_points row. Returns the new balance.
     */
    public function adjustKadoPoints(User $user, int $delta, User $admin): int
    {
        if ($delta === 0) {
            throw new InvalidArgumentException('The delta must not be 0.');
        }

        $ledger = app(KadoLedger::class);
        $periodId = Period::current()->value('id');
        $delta > 0
            ? $ledger->credit($user->id, $delta, KadoPointReason::ADMIN_ADJUSTMENT, $admin, $periodId)
            : $ledger->debit($user->id, -$delta, KadoPointReason::ADMIN_ADJUSTMENT, $admin, $periodId);

        return (int) User::query()->whereKey($user->id)->value('kado_points');
    }

    /**
     * Games given (or taken back) by an admin, added to the counters of the moment (GAME_COUNTERS => delta).
     * A counter never goes below 0: nothing is changed then and false is returned.
     */
    public function adjustGames(User $user, array $deltas): bool
    {
        $deltas = array_filter(array_intersect_key(array_map('intval', $deltas), array_flip(self::GAME_COUNTERS)));
        if (!$deltas) {
            return true;
        }

        $query = User::query()->whereKey($user->id);
        foreach ($deltas as $column => $delta) {
            if ($delta < 0) {
                $query->where($column, '>=', -$delta);
            }
        }

        $changed = $query->toBase()->incrementEach($deltas, ['updated_at' => now()]) > 0;
        if ($changed) {
            Realtime::send(new UserCountersChanged($user->id));
        }

        return $changed;
    }

    private function deleteScoresAfter(User $user, ?Closure $before = null): int
    {
        [$deleted, $promotionCaches] = DB::transaction(function () use ($user, $before) {
            if ($before) {
                $before();
            }

            // leaderboards used to compute the league promotions of the next period (and shown by the pages)
            $boards = $user->runs()
                ->whereNotNull('period_id')
                ->select('game_id', 'period_id')
                ->distinct()
                ->get();
            $promotionCaches = $boards->map(fn ($run) => $this->promotionScoresKey($run));
            $boards->each(fn (Run $run) => Realtime::send(new GameScoresChanged($run->game_id, $run->period_id, null)));
            $user->runs()->whereNotNull('daily_game_id')->distinct()->pluck('daily_game_id')
                ->each(fn (int $dailyGameId) => ScoreBoards::dailyChanged($dailyGameId));

            $deleted = $user->runs()->delete();
            $user->gamePeriodStars()->delete();
            $user->stars()->delete();

            return [$deleted, $promotionCaches];
        });

        $promotionCaches->each(fn (string $key) => cache()->forget($key));

        return $deleted;
    }

    // the leaderboard used to compute the league promotions of the game in the period of the run (cached by
    // ScoreService, forgotten like RunOutcome::forgetPromotionScores)
    private function promotionScoresKey(Run $run): string
    {
        return "promotion_scores_{$run->game_id}_{$run->period_id}";
    }
}
