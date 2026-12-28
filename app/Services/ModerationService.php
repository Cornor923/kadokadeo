<?php

namespace App\Services;

use App\Enums\BanReason;
use App\Enums\KadoPointReason;
use App\Events\GameScoresChanged;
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

    private function deleteScoresAfter(User $user, ?Closure $before = null): int
    {
        [$deleted, $boards] = DB::transaction(function () use ($user, $before) {
            if ($before) {
                $before();
            }

            // leaderboards used to compute the league promotions of the next period (and shown by the pages)
            $boards = $user->runs()
                ->whereNotNull('period_id')
                ->select('game_id', 'period_id')
                ->distinct()
                ->get();
            $boards->each(fn (Run $run) => Realtime::send(new GameScoresChanged($run->game_id, $run->period_id, null)));
            $user->runs()->whereNotNull('daily_game_id')->distinct()->pluck('daily_game_id')
                ->each(fn (int $dailyGameId) => ScoreBoards::dailyChanged($dailyGameId));

            $deleted = $user->runs()->delete();
            $user->gamePeriodStars()->delete();
            $user->stars()->delete();

            return [$deleted, $boards];
        });

        $boards->each(fn (Run $run) => app(Rankings::class)->forgetPromotions($run->game_id, $run->period_id));

        return $deleted;
    }
}
