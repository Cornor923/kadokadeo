<?php

namespace App\Services;

use App\Achievements\AchievementEventPayload;
use App\Achievements\AchievementRule;
use App\Achievements\AchievementRuleResult;
use App\Achievements\Events\GameRunCompleted;
use App\Achievements\Events\LeagueChanged;
use App\Achievements\SiteRule;
use App\Enums\AchievementCategory;
use App\Enums\AchievementProgressScope;
use App\Enums\KadoPointReason;
use App\Http\Resources\AchievementLevelResource;
use App\Models\Achievement;
use App\Models\AchievementEvent;
use App\Models\AchievementLevel;
use App\Models\Game;
use App\Models\Run;
use App\Models\User;
use App\Models\UserAchievementProgress;
use App\Settings\SiteSettings;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as BaseCollection;
use Illuminate\Support\Facades\DB;

class AchievementService
{
    /** @var ?list<AchievementRule> */
    private ?array $rules = null;

    /**
     * @param  Closure(): list<AchievementRule>  $resolveRules
     */
    public function __construct(private readonly Closure $resolveRules) {}

    /**
     * @return list<AchievementRule>
     */
    public function rules(): array
    {
        return $this->rules ??= ($this->resolveRules)();
    }

    public function handleGameRunCompleted(GameRunCompleted $event): array
    {
        return $this->handle($event);
    }

    public function handleLeagueChanged(LeagueChanged $event): array
    {
        return $this->handle($event);
    }

    private function handle(AchievementEventPayload $event): array
    {
        if (!app(SiteSettings::class)->achievements_enabled) {
            return [];
        }

        // (again after a deadlock: the runs of every game of a player lock his achievements of the site)
        return DB::transaction(function () use ($event) {
            if ($this->wasEventProcessed($event)) {
                return [];
            }

            $rules = $this->rulesWithAchievements($event);
            $progresses = $this->lockedProgresses($event->user()->id, $event->periodId(), array_column($rules, 'achievement'));
            $updates = [];

            foreach ($rules as ['rule' => $rule, 'achievement' => $achievement]) {
                $progress = $progresses->get($achievement->id);
                if (!$progress) {
                    continue;
                }

                $beforeValue = $progress->current_value;
                $beforeLevel = $progress->completed_level;
                $result = $rule->evaluate($event, $progress);

                if (!$result->changed) {
                    continue;
                }

                $this->advance($event->user(), $event->periodId(), $achievement, $progress, $result);

                if ($progress->current_value !== $beforeValue || $progress->completed_level !== $beforeLevel) {
                    $updates[] = $this->makeUpdatePayload($achievement, $progress, $beforeValue, $beforeLevel);
                }
            }

            $this->markEventProcessed($event);

            return $updates;
        }, 3);
    }

    /**
     * The achievements of the site of a player, from his whole history (kado:achievements:fill-site): the levels it reaches
     * are paid, without a notification. Called again, or after a run that counted, it only adds what is missing.
     *
     * @return Collection<int, AchievementLevel> the levels reached now
     */
    public function fillSite(User $user): Collection
    {
        return DB::transaction(function () use ($user) {
            $site = $this->siteAchievements();
            $progresses = $this->lockedProgresses($user->id, null, array_column($site, 'achievement'));
            $reached = new Collection();
            foreach ($site as ['rule' => $rule, 'achievement' => $achievement]) {
                $progress = $progresses->get($achievement->id);
                $reached->push(...$this->advance($user, null, $achievement, $progress, $rule->count($user, $progress), notify: false));
            }

            return $reached;
        }, 3);
    }

    /**
     * The players whose history has more games than what their achievements of the site counted: the ones fillSite has
     * something to give. Null while one of these achievements is missing (the seeder) or not active.
     */
    public function playersToFill(): ?int
    {
        $site = $this->siteAchievements();
        if (count($site) < count(array_filter($this->rules(), fn (AchievementRule $rule) => $rule instanceof SiteRule))) {
            return null;
        }

        $players = new BaseCollection();
        foreach ($site as ['rule' => $rule, 'achievement' => $achievement]) {
            $games = $rule->history()->groupBy('user_id')->select('user_id')->selectRaw('count(distinct game_id) as games');
            $players->push(...DB::query()->fromSub($games, 'history')
                ->leftJoin('user_achievement_progress as progress', fn ($join) => $join
                    ->on('progress.user_id', '=', 'history.user_id')
                    ->where('progress.achievement_id', $achievement->id)
                    ->where('progress.scope_key', 'lifetime'))
                ->whereRaw('history.games > coalesce(progress.current_value, 0)')
                ->pluck('history.user_id'));
        }

        return $players->unique()->count();
    }

    /**
     * A run that should not have counted (cheated, deleted): what it gave to the achievements of its player is taken back,
     * levels and their rewards included. The runs counted (achievement_events) are played again with and without it, and
     * only the difference is taken: a level the run did not cross stays, even if its target was raised since. A run that
     * did not count takes nothing: called again, nothing more goes. The achievements of the site lose its game, when no
     * other run of the player has its star (RunOutcome recounts the stars before).
     */
    public function takeBackRun(Run $run): void
    {
        DB::transaction(fn () => $this->takeBackSkins($run, $this->takeBackProgress($run, withSite: true)), 3);
    }

    /**
     * takeBackRun without the skins: the levels lost.
     *
     * @return BaseCollection<int, AchievementLevel>
     */
    private function takeBackProgress(Run $run, bool $withSite): BaseCollection
    {
        return DB::transaction(function () use ($run, $withSite) {
            $lost = new BaseCollection();
            $event = $this->runEvents($run->user_id)->where('source_id', (string) $run->id)->first();
            $site = $this->siteAchievements();
            $user = User::query()->findOrFail($run->user_id);
            $game = Game::query()->findOrFail($run->game_id);
            $achievements = $this->replayableAchievements($game);
            // locked first: a run finishing now waits, or is in the runs read below
            $progresses = UserAchievementProgress::query()
                ->where('user_id', $user->id)
                ->whereIn('achievement_id', [...$achievements->pluck('id'), ...array_map(fn (array $found) => $found['achievement']->id, $site)])
                ->where('scope_key', 'lifetime')
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('achievement_id');

            foreach ($withSite ? $site : [] as ['rule' => $rule, 'achievement' => $achievement]) {
                $progress = $progresses->get($achievement->id);
                if (isset($progress->state[$game->id]) && $rule->losesGameWith($run)) {
                    $games = array_diff_key($progress->state, [$game->id => 1]);
                    $left = new UserAchievementProgress(['current_value' => count($games), 'state' => $games]);
                    $lost->push(...$this->takeBackFrom($user, $run, $achievement, $progress, $progress->replicate(), $left));
                }
            }
            if (!$event) {
                return $lost;
            }

            $runs = Run::query()->withTrashed()->withoutReplay()
                ->where('user_id', $user->id)
                ->where('game_id', $game->id)
                ->whereIn('id', $this->runEvents($user->id)->select('source_id'))
                ->orderBy('completed_at')
                ->orderBy('id')
                ->get();
            $with = $this->replayRuns($user, $game, $achievements, $runs);
            $without = $this->replayRuns($user, $game, $achievements, $runs->reject(fn (Run $other) => $other->is($run)));

            foreach ($achievements as $achievement) {
                $progress = $progresses->get($achievement->id);
                $counted = $with[$achievement->id] ?? null;
                if ($progress && $counted) {
                    $lost->push(...$this->takeBackFrom($user, $run, $achievement, $progress, $counted, $without[$achievement->id] ?? null));
                }
            }

            $event->delete();

            return $lost;
        });
    }

    /**
     * The skins of the levels lost, whatever their reward and their skin of now (the one a level gave may be another one).
     * Not of a level the player has: reached again meanwhile (correctRunStats).
     *
     * @param  BaseCollection<int, AchievementLevel>  $lost
     */
    private function takeBackSkins(Run $run, BaseCollection $lost): void
    {
        foreach ($lost as $level) {
            $reached = UserAchievementProgress::query()
                ->where('user_id', $run->user_id)
                ->where('achievement_id', $level->achievement_id)
                ->where('completed_level', '>=', $level->level)
                ->exists();
            if (!$reached) {
                app(SkinService::class)->takeBack($run->user, $level);
            }
        }
    }

    // what the rules read in these stats is what they read in the stats of the run (the stats they don't read may differ:
    // Tubulo sends real times, a replay can't give them back)
    public function givesTheSame(Run $run, array $stats): bool
    {
        $user = new User();
        $game = Game::query()->findOrFail($run->game_id);
        $achievements = $this->replayableAchievements($game);
        $given = fn (array $runStats) => array_map(
            fn (UserAchievementProgress $progress) => [$progress->current_value, $progress->state],
            $this->replayRuns($user, $game, $achievements, new Collection([$run->replicate()->forceFill(['score_details' => $runStats])])),
        );

        return $given($run->score_details ?? []) == $given($stats);
    }

    // the stats of a run that counted, read from its replay: it counts with them instead of the ones the game sent. The
    // skins go last: the one of a level kept stays worn, and is not announced again
    public function correctRunStats(Run $run, array $stats): void
    {
        DB::transaction(function () use ($run, $stats) {
            $lost = $this->takeBackProgress($run, withSite: false);
            $run->update(['score_details' => $stats]);
            $this->handleGameRunCompleted(new GameRunCompleted($run->user, $run->game, $run, $stats));
            $this->takeBackSkins($run, $lost);
        });
    }

    // (off: it could not count again)
    public function canCorrect(Run $run): bool
    {
        return app(SiteSettings::class)->achievements_enabled
            && $this->runEvents($run->user_id)->where('source_id', (string) $run->id)->exists();
    }

    /**
     * The part of the progress of the player that comes from the run: what $counted (all its runs) has more than $left.
     *
     * @return Collection<int, AchievementLevel> the levels lost
     */
    private function takeBackFrom(User $user, Run $run, Achievement $achievement, UserAchievementProgress $progress, UserAchievementProgress $counted, ?UserAchievementProgress $left): Collection
    {
        $levelsLost = $this->levelOf($achievement, $counted->current_value) - $this->levelOf($achievement, $left->current_value ?? 0);
        $beforeLevel = $progress->completed_level;

        $progress->current_value = max(0, $progress->current_value - ($counted->current_value - ($left->current_value ?? 0)));
        $progress->completed_level = max(0, $beforeLevel - max(0, $levelsLost));
        $progress->state = $left->state ?? [];
        if ($progress->completed_level === 0) {
            $progress->completed_at = null;
        }
        $progress->save();

        $lost = $achievement->levels
            ->where('level', '>', $progress->completed_level)
            ->where('level', '<=', $beforeLevel);
        foreach ($lost->where('reward', '>', 0) as $level) {
            app(KadoLedger::class)->debit($user, $level->reward, KadoPointReason::ACHIEVEMENT_TAKEN_BACK, $level, $run->period_id);
        }

        return $lost;
    }

    /**
     * The progress the runs give from nothing, by achievement.
     *
     * @param  Collection<int, Achievement>  $achievements
     * @param  Collection<int, Run>  $runs
     * @return array<int, UserAchievementProgress>
     */
    private function replayRuns(User $user, Game $game, Collection $achievements, Collection $runs): array
    {
        $byKey = $achievements->keyBy('key');
        $progresses = [];
        foreach ($runs as $run) {
            $event = new GameRunCompleted($user, $game, $run, $run->score_details ?? []);
            foreach ($this->rules() as $rule) {
                $achievement = $byKey->get($rule->achievementKey());
                if (!$achievement || $rule->category() !== $achievement->category || !$rule->supports($event)) {
                    continue;
                }

                $progress = $progresses[$achievement->id] ??= new UserAchievementProgress(['current_value' => 0, 'completed_level' => 0, 'state' => []]);
                $result = $rule->evaluate($event, $progress);
                if ($result->changed) {
                    $progress->current_value = $result->progress;
                    if ($result->state !== null) {
                        $progress->state = $result->state;
                    }
                }
            }
        }

        return $progresses;
    }

    /**
     * The achievements a run of this game gives alone: not the ones counted on all the games, or by period.
     *
     * @return Collection<int, Achievement>
     */
    private function replayableAchievements(Game $game): Collection
    {
        return Achievement::query()
            ->with('levels')
            ->where('game_id', $game->id)
            ->where('category', AchievementCategory::GAME->value)
            ->where('progress_scope', AchievementProgressScope::LIFETIME->value)
            ->where('is_active', true)
            ->get();
    }

    /**
     * The achievements of the site with their rule, the ones counted over all the periods.
     *
     * @return list<array{rule: SiteRule, achievement: Achievement}>
     */
    private function siteAchievements(): array
    {
        $achievements = Achievement::query()
            ->with('levels')
            ->whereNull('game_id')
            ->where('category', AchievementCategory::GLOBAL->value)
            ->where('progress_scope', AchievementProgressScope::LIFETIME->value)
            ->where('is_active', true)
            ->get()
            ->keyBy('key');

        $found = [];
        foreach ($this->rules() as $rule) {
            if ($rule instanceof SiteRule && $achievements->has($rule->achievementKey())) {
                $found[] = ['rule' => $rule, 'achievement' => $achievements[$rule->achievementKey()]];
            }
        }

        return $found;
    }

    /**
     * @return Builder<AchievementEvent>
     */
    private function runEvents(int $userId): Builder
    {
        return AchievementEvent::query()
            ->where('user_id', $userId)
            ->where('event_type', GameRunCompleted::class)
            ->where('source_type', Run::class);
    }

    private function levelOf(Achievement $achievement, int $value): int
    {
        return $achievement->levels->where('target', '<=', $value)->max('level') ?? 0;
    }

    private function wasEventProcessed(AchievementEventPayload $event): bool
    {
        return AchievementEvent::query()
            ->where('event_type', $event::class)
            ->where('source_type', $event->sourceType())
            ->where('source_id', $event->sourceId())
            ->exists();
    }

    private function markEventProcessed(AchievementEventPayload $event): void
    {
        AchievementEvent::query()->create([
            'user_id' => $event->user()->id,
            'event_type' => $event::class,
            'source_type' => $event->sourceType(),
            'source_id' => $event->sourceId(),
            'processed_at' => now(),
        ]);
    }

    /**
     * The rules of the event with their achievement, which is active: its achievements are read once.
     *
     * @return list<array{rule: AchievementRule, achievement: Achievement}>
     */
    private function rulesWithAchievements(AchievementEventPayload $event): array
    {
        $rules = array_filter($this->rules(), fn (AchievementRule $rule) => $rule->supports($event));
        if ($rules === []) {
            return [];
        }

        $gameId = $event->game()->id;
        $achievements = Achievement::query()
            ->with('levels', 'game')
            ->where('is_active', true)
            ->where(fn ($query) => $query->where('game_id', $gameId)->orWhereNull('game_id'))
            ->get();

        $found = [];
        foreach ($rules as $rule) {
            $ofTheGame = $rule->category() === AchievementCategory::GAME || $rule->gameKey() !== null;
            $achievement = $achievements->first(fn (Achievement $achievement) => $achievement->key === $rule->achievementKey()
                && $achievement->category === $rule->category()
                && $achievement->game_id === ($ofTheGame ? $gameId : null));
            if ($achievement) {
                $found[] = ['rule' => $rule, 'achievement' => $achievement];
            }
        }

        return $found;
    }

    /**
     * The progress of the player in these achievements, created when missing and locked until the end of the transaction
     * of handle(): two runs of the player finished at once progress one after the other (each from the value saved by the
     * other, a level crossed and paid once). None for an achievement by period out of a period.
     *
     * @param  list<Achievement>  $achievements
     * @return BaseCollection<int, UserAchievementProgress>
     */
    private function lockedProgresses(int $userId, ?int $currentPeriodId, array $achievements): BaseCollection
    {
        $scopes = [];
        foreach ($achievements as $achievement) {
            $periodId = $achievement->progress_scope === AchievementProgressScope::PER_PERIOD ? $currentPeriodId : null;
            if ($achievement->progress_scope !== AchievementProgressScope::PER_PERIOD || $periodId !== null) {
                $scopes[$achievement->id] = ['achievement' => $achievement, 'period_id' => $periodId, 'scope_key' => $periodId === null ? 'lifetime' : 'period:'.$periodId];
            }
        }

        // (always in the same order: two runs lock them one after the other)
        $lock = fn () => UserAchievementProgress::query()
            ->where('user_id', $userId)
            ->whereIn('achievement_id', array_keys($scopes))
            ->whereIn('scope_key', array_unique(array_column($scopes, 'scope_key')))
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('achievement_id');

        $progresses = $lock();
        $missing = array_diff_key($scopes, $progresses->all());
        if ($missing === []) {
            return $progresses;
        }

        $now = now();
        // (another run may create them at the same time)
        UserAchievementProgress::query()->insertOrIgnore(array_map(fn (array $scope) => [
            'user_id' => $userId,
            'achievement_id' => $scope['achievement']->id,
            'game_id' => $scope['achievement']->game_id,
            'period_id' => $scope['period_id'],
            'scope_key' => $scope['scope_key'],
            'current_value' => 0,
            'completed_level' => 0,
            'state' => '[]',
            'created_at' => $now,
            'updated_at' => $now,
        ], array_values($missing)));

        return $lock();
    }

    /**
     * The progress moved to the result of its rule, its levels paid, and saved.
     *
     * @return Collection<int, AchievementLevel> the levels reached now
     */
    private function advance(User $user, ?int $periodId, Achievement $achievement, UserAchievementProgress $progress, AchievementRuleResult $result, bool $notify = true): Collection
    {
        $beforeLevel = $progress->completed_level;
        $progress->current_value = $result->progress;
        if ($result->state !== null) {
            $progress->state = $result->state;
        }
        $this->updateCompletedLevel($progress, $achievement);
        $reached = $this->grantLevelRewards($user, $periodId, $achievement, $beforeLevel, $progress->completed_level, $notify);
        $progress->save();

        return $reached;
    }

    private function updateCompletedLevel(UserAchievementProgress $progress, Achievement $achievement): void
    {
        $completedLevel = $this->levelOf($achievement, $progress->current_value);

        // a level reached stays reached (a target raised later, a progress going down): its reward was paid
        $progress->completed_level = max($progress->completed_level, $completedLevel);

        if ($completedLevel > 0 && !$progress->completed_at) {
            $progress->completed_at = now();
        }
    }

    /**
     * @return Collection<int, AchievementLevel>
     */
    private function grantLevelRewards(User $user, ?int $periodId, Achievement $achievement, int $beforeLevel, int $afterLevel, bool $notify): Collection
    {
        $levels = $achievement->levels
            ->where('level', '>', $beforeLevel)
            ->where('level', '<=', $afterLevel);

        foreach ($levels as $level) {
            app(KadoLedger::class)->credit($user, $level->reward, KadoPointReason::ACHIEVEMENT, $level, $periodId);
            if ($level->skin !== null) {
                app(SkinService::class)->grant($user, $level->skin, $level, $notify);
            }
        }

        return $levels;
    }

    private function makeUpdatePayload(Achievement $achievement, UserAchievementProgress $progress, int $beforeValue, int $beforeLevel): array
    {
        $currentLevel = $achievement->levels
            ->where('level', $progress->completed_level)
            ->first();
        $nextLevel = $achievement->levels
            ->where('level', '>', $progress->completed_level)
            ->sortBy('level')
            ->first();
        $unlockedLevels = $achievement->levels
            ->where('level', '>', $beforeLevel)
            ->where('level', '<=', $progress->completed_level)
            ->values();

        return [
            'id' => $achievement->id,
            'type' => $progress->completed_level > $beforeLevel ? 'unlocked' : 'progressed',
            'achievement_key' => $achievement->key,
            'category' => $achievement->category->value,
            'game_key' => $achievement->game?->game_key,
            'progress_before' => $beforeValue,
            'progress' => $progress->current_value,
            'completed_level_before' => $beforeLevel,
            'completed_level' => $progress->completed_level,
            'current_level' => $currentLevel ? AchievementLevelResource::make($currentLevel) : null,
            'next_level' => $nextLevel ? AchievementLevelResource::make($nextLevel) : null,
            'newly_unlocked_levels' => AchievementLevelResource::collection($unlockedLevels),
            'rewarded_points' => $unlockedLevels->sum('reward'),
        ];
    }
}
