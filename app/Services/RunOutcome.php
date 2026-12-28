<?php

namespace App\Services;

use App\Achievements\Events\GameRunCompleted;
use App\Enums\AntiCheatBit;
use App\Enums\KadoPointReason;
use App\Enums\RunVerification;
use App\Events\UserRefresh;
use App\Exceptions\DailyRunClosedException;
use App\Exceptions\RunAlreadyCompletedException;
use App\Exceptions\RunNotSavedException;
use App\Jobs\EvaluateRunSuspicion;
use App\Jobs\VerifyRunReplay;
use App\Models\Game;
use App\Models\GamePeriodStar;
use App\Models\Period;
use App\Models\Run;
use App\Models\UserStar;
use App\Settings\AntiCheatSettings;
use App\Settings\SiteSettings;
use App\Support\Realtime;
use App\Support\ReplayHeader;
use App\Support\ScoreBoards;
use Illuminate\Support\Facades\DB;

/**
 * What a finished run gives, and taking it back: the only way to change the outcome of a run. A run that counts
 * (finished, not cheated, not deleted) gives its contract points, the stars of its score in its period (and their Kado
 * points, SiteSettings::starRewards), its effect on
 * the clan of its player (an attack, a defense, a mission step), its progress to the achievements, and its place in
 * the leaderboards. Found cheated or deleted, all of it is taken back; cleared or restored, all of it is given back
 * except its effect on the clan (the attack may be over, the mission past).
 *
 * Once the run itself is saved, each of its effects is done on its own: a failing one is reported and stops nothing
 * else, above all not the verification of its replay (a run can't be sent again).
 */
class RunOutcome
{
    // the counters of user_stars, by star
    private const STAR_COLUMNS = ['green_stars', 'orange_stars', 'red_stars', 'purple_stars'];

    public function __construct(
        private readonly KadoLedger $ledger,
        private readonly Rankings $rankings,
        private readonly AchievementService $achievements,
        private readonly ClanRunService $clanRuns,
        private readonly DailyRankingService $dailyRanking,
    ) {}

    /**
     * The run finished with what its game sent (RunPayloadDecoder::decode), once: a run sent again (offline retry,
     * lost response, two requests at once) is refused (RunAlreadyCompletedException), a daily run after the end of
     * its period too (DailyRunClosedException). What the page of the game shows at the end of the run is returned.
     *
     * @return array{is_best: bool, previous_star: int, current_star: int, people_to_beat: int, achievement_updates: array, clan: ?array}
     */
    public function finish(Run $run, array $sent): array
    {
        $this->assertFinishable($run);

        // (a run begun during the close of a period has none: the leaderboards of the current one)
        $periodId = $run->period_id ?? Period::current()->first()?->id;
        $previousBestScore = $this->rankings->bestRun($run->game, $run->user_id, $periodId)->score ?? 0;

        try {
            $run = $this->save($run, $sent);
        } catch (RunAlreadyCompletedException $e) {
            throw $e;
        } catch (\Throwable $e) {
            throw new RunNotSavedException($e);
        }

        $this->isolated(fn () => $this->grantStars($run));
        // the score of an attack, a defense or a mission step of the clan of the player
        $clan = $this->isolated(fn () => $this->clanRuns->handleRunCompleted($run));

        // the score is sent by the game: the replay of a run that counts is played again on the server
        if ($this->shouldVerify($run, $previousBestScore)) {
            $this->verify($run);
        } elseif ($this->shouldSampleForAnalysis($run)) {
            // (and some others, for the analysis of their moves)
            $this->verify($run, config('kado.replay_analysis.queue'));
        }
        // a run played with help (a script showing the moves...): in the queue of the suspicious runs of the admin
        if (!$run->is_cheat) {
            EvaluateRunSuspicion::dispatch($run->id);
        }

        // after the verification: its rules read the stats sent by the game, anything can be in them
        $achievementUpdates = $run->is_cheat ? [] : ($this->isolated(fn () => $this->countForAchievements($run)) ?? []);
        if ($this->shouldVerifyAchievements($run, $achievementUpdates)) {
            $this->verify($run, config('kado.replay_analysis.queue'));
        }

        $isBest = !$run->is_cheat && $run->score > $previousBestScore;
        // a new best score of the player: the promotions of the leagues may change (cached otherwise)
        if (!$run->is_cheat && $run->score >= $previousBestScore) {
            $this->rankings->runChanged($run);
        }
        $toBeat = $this->rankings->playersAbove($run->game, $periodId, $run->league_id, $run->score);
        // the pages showing the leaderboards: a new best of the player in the top 10 of his league, or a record of the
        // game (realtime, App\Support\ScoreBoards); the top 10 of the daily game
        if ($isBest) {
            $worldBest = $this->rankings->playersAbove($run->game, null, null, $run->score) === 0;
            if ($toBeat < 10 || $worldBest) {
                ScoreBoards::changed($run, $worldBest, daily: false);
            }
        }
        if (!$run->is_cheat && $run->daily_game_id && ($this->rankings->dailyPosition($run->daily_game_id, $run->user_id) ?? PHP_INT_MAX) <= 10) {
            ScoreBoards::dailyChanged($run->daily_game_id);
        }

        $previousStar = $run->game->getStarFromScore($previousBestScore);

        return [
            'is_best' => $isBest,
            'previous_star' => $previousStar,
            'current_star' => $run->is_cheat ? $previousStar : $run->game->getStarFromScore($run->score),
            'people_to_beat' => $toBeat,
            'achievement_updates' => $achievementUpdates,
            'clan' => $clan,
        ];
    }

    // a run that can still be finished: refused when it was sent again (RunAlreadyCompletedException), or when it is a
    // daily run whose period is over (DailyRunClosedException). The page checks it before reading what the game sent
    public function assertFinishable(Run $run): void
    {
        if ($run->completed_at !== null) {
            throw new RunAlreadyCompletedException();
        }
        if ($run->dailyGame && $this->dailyRanking->isClosed($run->dailyGame)) {
            throw new DailyRunClosedException();
        }
    }

    // a run found cheated after it counted (App\Jobs\VerifyRunReplay, the admin): out of the leaderboards, all it gave
    // taken back. Called again, it takes nothing more
    public function markCheated(Run $run): void
    {
        DB::transaction(function () use ($run) {
            $run->update(['is_cheat' => true]);
            $this->settleContract($run, KadoPointReason::CHEATED_RUN);
            $this->recomputeStars($run);
        });
        $this->isolated(fn () => $this->clanRuns->revertRun($run));
        $this->isolated(fn () => $this->achievements->takeBackRun($run));
        $this->leaderboardsChanged($run);
    }

    // a run marked cheated by mistake (the admin): back in the leaderboards with what it gave, but not its effect on the
    // clan. Returns false when it was not cheated
    public function clearCheat(Run $run): bool
    {
        if (!$run->is_cheat) {
            return false;
        }

        DB::transaction(function () use ($run) {
            $run->update(['is_cheat' => false]);
            $this->settleContract($run, KadoPointReason::CHEATED_RUN);
            $this->recomputeStars($run);
        });
        // (a deleted run counts again once restored)
        if (!$run->trashed()) {
            $this->isolated(fn () => $this->countForAchievements($run));
        }
        $this->leaderboardsChanged($run);

        return true;
    }

    // a run deleted from the admin: soft-deleted (restore gives it back) or for good ($force), out of the leaderboards
    // with all it gave taken back
    public function delete(Run $run, bool $force = false): bool
    {
        DB::transaction(function () use ($run) {
            if (!$run->trashed()) {
                $run->delete();
            }
            $this->settleContract($run, KadoPointReason::DELETED_RUN);
            $this->recomputeStars($run);
        });
        // (on the row still there: they read it)
        $this->isolated(fn () => $this->clanRuns->revertRun($run));
        $this->isolated(fn () => $this->achievements->takeBackRun($run));
        if ($force) {
            $run->forceDelete();
        }
        $this->leaderboardsChanged($run);

        return true;
    }

    // a deleted run restored from the admin: back in the leaderboards with what it gave (the runs deleted with all the
    // scores of a player, ModerationService::deleteScores, kept their points), but not its effect on the clan. Returns
    // false when it was not deleted
    public function restore(Run $run): bool
    {
        if (!$run->trashed()) {
            return false;
        }

        DB::transaction(function () use ($run) {
            $run->restore();
            $this->settleContract($run, KadoPointReason::DELETED_RUN);
            $this->recomputeStars($run);
        });
        if (!$run->is_cheat) {
            $this->isolated(fn () => $this->countForAchievements($run));
        }
        $this->leaderboardsChanged($run);

        return true;
    }

    // the run saved with what its game sent, once: the run is locked, a second request sent meanwhile waits, then finds
    // it finished. Its contract points are paid with it
    private function save(Run $run, array $sent): Run
    {
        if ($run->id !== data_get($sent, 'run_id')) {
            throw new \Error(sprintf('Run ID mismatch. Expected %s, got %s', $run->id, data_get($sent, 'run_id')));
        }
        $replay = data_get($sent, 'replay');
        $antiCheat = (int) data_get($sent, 'ac', 0);
        // (inflated once, outside the lock)
        $header = ReplayHeader::parse($replay);

        return DB::transaction(function () use ($run, $sent, $replay, $header, $antiCheat) {
            $run = Run::query()->whereKey($run->id)->lockForUpdate()->firstOrFail();
            if ($run->completed_at !== null) {
                throw new RunAlreadyCompletedException();
            }

            $realEnd = now();
            $run->play_time_seconds = (int) $realEnd->diffInSeconds($run->created_at, true);
            $run->completed_at = $realEnd;
            $run->score = data_get($sent, 'score');
            $run->replay = $replay;
            $run->score_details = data_get($sent, 'data');
            $run->is_cheat = AntiCheatBit::hardBits($antiCheat) !== 0 || !$this->hasExpectedRngStir($run, $header);
            $run->anticheat_flags = $antiCheat;
            $run->replay_frames = $header?->frames;
            $run->save();
            if ($this->earnsContract($run)) {
                $this->ledger->credit($run->user_id, $run->contract_points, KadoPointReason::CONTRACT_COMPLETED, $run, $run->period_id);
            }

            return $run;
        });
    }

    // apart from the daily game, the game stirs its draws with the frames and the inputs, and the time of the inputs
    // (the coming pieces can't be listed from the seed, nor predicted before an input): a replay without it comes from a
    // modified game. Replays of older versions (no header flag) are accepted while their game version is still the
    // one sent by the page.
    private function hasExpectedRngStir(Run $run, ?ReplayHeader $header): bool
    {
        if ($run->daily_game_id !== null || $header === null) {
            return true;
        }

        $settings = app(AntiCheatSettings::class);

        return ($header->hasRngStir() || !$settings->require_rng_stir)
            && ($header->hasInputPhases() || !$settings->require_input_phases);
    }

    private function earnsContract(Run $run): bool
    {
        return !$run->is_cheat && !$run->trashed() && $run->contract_score > 0 && $run->score >= $run->contract_score;
    }

    // the contract points of the run brought to what it earns now: given back (or paid for the first time, a run
    // cheated from its end and cleared), or taken back with $down
    private function settleContract(Run $run, KadoPointReason $down): void
    {
        $paidBefore = $this->ledger->net($run->user_id, $run, [KadoPointReason::CONTRACT_COMPLETED]) > 0;
        $this->ledger->settle(
            $run->user_id,
            $run,
            $this->earnsContract($run) ? $run->contract_points : 0,
            $paidBefore ? KadoPointReason::RESTORED_RUN : KadoPointReason::CONTRACT_COMPLETED,
            $down,
            $run->period_id,
        );
    }

    private function countForAchievements(Run $run): array
    {
        return $this->achievements->handleGameRunCompleted(new GameRunCompleted(
            user: $run->user,
            game: $run->game,
            run: $run,
            stats: $run->score_details ?? [],
        ));
    }

    // the runs that count: a personal best (the leaderboards), a contract (kadopoints), the daily game, or a run of the
    // clan (an attack, a defense, a mission step: its score counts for the clan even below the best of the player)
    private function shouldVerify(Run $run, int $previousBestScore): bool
    {
        if (!app(AntiCheatSettings::class)->verifier_enabled || $run->is_cheat) {
            return false;
        }

        return $run->score > $previousBestScore
            || ($run->contract_score > 0 && $run->score >= $run->contract_score)
            || $run->daily_game_id !== null
            || $this->clanRuns->isClanRun($run);
    }

    // a run not verified otherwise, verified anyway for the analysis of its moves (a share of them)
    private function shouldSampleForAnalysis(Run $run): bool
    {
        $settings = app(AntiCheatSettings::class);

        return $settings->verifier_enabled && !$run->is_cheat && $settings->analysis_sample_rate > 0
            && $settings->hasAnalyzer($run->game->game_key) && mt_rand() / mt_getrandmax() < $settings->analysis_sample_rate;
    }

    /**
     * A run that unlocked a level with a reward (Kado points or a skin): the score of the game says nothing of the stats that gave it.
     *
     * @param  array<int, array<string, mixed>>  $achievementUpdates  (AchievementService)
     */
    private function shouldVerifyAchievements(Run $run, array $achievementUpdates): bool
    {
        $settings = app(AntiCheatSettings::class);

        return $settings->verifier_enabled && $settings->verifier_achievements && !$run->is_cheat && $run->verification === null
            && array_any($achievementUpdates, fn (array $update) => $update['rewarded_points'] > 0
                || $update['newly_unlocked_levels']->collection->contains(fn ($level) => $level->skin !== null));
    }

    private function verify(Run $run, ?string $queue = null): void
    {
        $run->update(['verification' => RunVerification::PENDING]);
        $job = VerifyRunReplay::dispatch($run->id);
        if ($queue !== null) {
            $job->onQueue($queue);
        }
    }

    // each star of the score of the run in its period, once (unique index): two runs of the player finished at once
    // count it once, and the counters are incremented, and the star paid, by what was really inserted
    private function grantStars(Run $run): void
    {
        DB::transaction(fn () => $this->insertStars($run));
    }

    private function insertStars(Run $run): void
    {
        // (a player banned while their run was finishing: the ban took their stars back, the run gives none)
        if ($run->is_cheat || !$run->period_id || $run->user->isBanned()) {
            return;
        }
        $gainedStar = $run->game->getStarFromScore($run->score);
        if ($gainedStar === -1) {
            return;
        }
        // (createOrFirst when it is missing: two runs at once create it once)
        $userStars = $run->user->stars()->firstOrCreate(['period_id' => $run->period_id]);

        $now = now();
        $increments = [];
        for ($star = 0; $star <= $gainedStar; $star++) {
            $inserted = GamePeriodStar::query()->insertOrIgnore([
                'game_id' => $run->game_id,
                'period_id' => $run->period_id,
                'user_id' => $run->user_id,
                'star' => $star,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            if ($inserted > 0) {
                $increments[self::STAR_COLUMNS[$star]] = 1;
                $this->payStar($run, $star, true);
            }
        }
        if ($increments) {
            UserStar::query()->whereKey($userStars->getKey())->incrementEach($increments);
        }
    }

    // the stars of the player in the game and period of the run, from the best score of the runs left
    private function recomputeStars(Run $run): void
    {
        if (!$run->period_id) {
            return;
        }

        $best = Run::query()
            ->counted()
            ->where('period_id', $run->period_id)
            ->where('game_id', $run->game_id)
            ->where('user_id', $run->user_id)
            ->max('score');
        $gainedStar = $best === null ? -1 : Game::query()->findOrFail($run->game_id)->getStarFromScore((int) $best);

        $now = now();
        $changes = [];
        foreach (self::STAR_COLUMNS as $star => $column) {
            $row = ['game_id' => $run->game_id, 'period_id' => $run->period_id, 'user_id' => $run->user_id, 'star' => $star];
            if ($star <= $gainedStar) {
                if (GamePeriodStar::query()->insertOrIgnore([...$row, 'created_at' => $now, 'updated_at' => $now]) > 0) {
                    $changes[$column] = 1;
                    $this->payStar($run, $star, true);
                }
            } elseif (GamePeriodStar::query()->where($row)->delete() > 0) {
                $changes[$column] = -1;
                $this->payStar($run, $star, false);
            }
        }

        if ($changes) {
            $userStars = UserStar::query()->firstOrCreate(['user_id' => $run->user_id, 'period_id' => $run->period_id]);
            UserStar::query()->whereKey($userStars->getKey())->incrementEach($changes);
        }
    }

    // the Kado points of a star of the player on the game of the run in its period: the value of its colour when it is
    // won (a red star from nothing: green, orange and red, SiteSettings::starRewards), all of it taken back when it is
    // lost (the run found cheated, deleted), paid again when it comes back
    private function payStar(Run $run, int $star, bool $won): void
    {
        $owed = $won ? max(0, app(SiteSettings::class)->starRewards()[$star] ?? 0) : 0;
        $source = ['game star', "{$run->period_id}-{$run->game_id}-{$star}"];
        $this->ledger->settle($run->user_id, $source, $owed, KadoPointReason::STAR_REWARD, KadoPointReason::STAR_REWARD_TAKEN_BACK, $run->period_id);
    }

    // a run in or out of the leaderboards: the promotions computed again, the pages showing them, the stars of the player
    private function leaderboardsChanged(Run $run): void
    {
        $this->rankings->runChanged($run);
        ScoreBoards::changed($run);
        Realtime::send(new UserRefresh($run->user_id));
    }

    // an effect of a run saved: reported when it fails, the others are done
    private function isolated(\Closure $effect): mixed
    {
        try {
            return $effect();
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }
}
