<?php

namespace App\Services;

use App\Events\PeriodStarted;
use App\Models\Period;
use App\Support\Realtime;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The close of a period (« Clôture »): its leagues closed (memberships carried over, promotions), then its rewards
 * (poids plume, clans, daily game, stars), and the next period opened. Each step done is written on the closed period
 * (closed_steps): a step that failed is done again by resume, never one that was done.
 *
 * The next period becomes current (Period::current) only once the leagues are closed, in one transaction: a run started
 * during the close would otherwise take the league of before the promotion, and its membership would collide with the
 * one the close inserts. Until then Period::current finds no period: the runs started during the close are outside of
 * any period. The rewards come after the commit: they keep that transaction short (the rows of the rewarded players stay
 * locked until it ends), and a failure there takes back neither the next period nor the other rewards. Each one pays a
 * player once when it is done again.
 */
class PeriodClosure
{
    public const STEPS = ['leagues', 'poids_plume', 'clans', 'daily_ranking', 'stars'];

    public function __construct(
        private readonly LeagueService $leagues,
        private readonly PoidsPlumeService $poidsPlume,
        private readonly ClanPeriodService $clans,
        private readonly DailyRankingService $dailyRanking,
        private readonly StarRewardService $stars,
    ) {}

    /**
     * $closed (none for the first period) closed and the next period opened from $start to $end. Returns the next
     * period and whether every reward was given (a failure is reported, resume does it again).
     *
     * @return array{0: Period, 1: bool}
     */
    public function close(?Period $closed, CarbonInterface $start, CarbonInterface $end): array
    {
        $next = DB::transaction(function () use ($closed, $start, $end) {
            $next = Period::query()->create(['start_at' => $start, 'end_at' => $end]);
            if ($closed) {
                $this->leagues->closePeriod($closed, $next);
                $this->done($closed, 'leagues');
            }

            return $next;
        });

        $complete = $closed === null || $this->reward($closed);
        // the pages open: the period, the leagues, the scores, the clans
        Realtime::send(new PeriodStarted());

        return [$next, $complete];
    }

    // held while a close runs (kado:prepare-new-period), and by what must not run meanwhile (a reward paid twice)
    public function lock(): Lock
    {
        return Cache::lock('kado:prepare-new-period', 7200);
    }

    // the rewards of the periods whose close stopped before its end, given; false when one failed again
    public function resume(): bool
    {
        $complete = true;
        foreach ($this->unfinished() as $period) {
            $complete = $this->reward($period) && $complete;
        }

        return $complete;
    }

    // the periods whose close stopped before its end (resume gives the rest)
    /** @return Collection<int, Period> */
    public function unfinished(): Collection
    {
        return Period::query()->whereNotNull('closed_steps')->orderBy('id')->get()->reject(fn (Period $period) => $this->isClosed($period))->values();
    }

    public function isClosed(Period $period): bool
    {
        return array_diff(self::STEPS, array_keys($period->closed_steps ?? [])) === [];
    }

    // each reward not given yet, on its own
    private function reward(Period $closed): bool
    {
        $complete = true;
        foreach (['poids_plume' => $this->poidsPlume, 'clans' => $this->clans, 'daily_ranking' => $this->dailyRanking, 'stars' => $this->stars] as $step => $service) {
            if (isset($closed->closed_steps[$step])) {
                continue;
            }
            try {
                $service->closePeriod($closed);
                $this->done($closed, $step);
            } catch (\Throwable $e) {
                report($e);
                $complete = false;
            }
        }

        return $complete;
    }

    private function done(Period $period, string $step): void
    {
        $period->update(['closed_steps' => [...($period->closed_steps ?? []), $step => now()->toIso8601String()]]);
    }
}
