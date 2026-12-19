<?php

namespace Tests\Feature;

use App\Achievements\Events\GameRunCompleted;
use App\Enums\AchievementCategory;
use App\Enums\AchievementProgressScope;
use App\Enums\KadoPointReason;
use App\Enums\RunFlagRule;
use App\Enums\SkinOrigin;
use App\Jobs\GiveLevelSkin;
use App\Jobs\VerifyRunReplay;
use App\Models\Achievement;
use App\Models\AchievementLevel;
use App\Models\Game;
use App\Models\Period;
use App\Models\Run;
use App\Models\RunFlag;
use App\Models\User;
use App\Models\UserAchievementProgress;
use App\Models\UserNotification;
use App\Models\UserSkin;
use App\Services\AchievementService;
use App\Services\RunOutcome;
use App\Services\SkinService;
use App\Settings\SiteSettings;
use App\Settings\SkinSettings;
use Database\Seeders\AchievementsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\WithoutStarRewards;
use Tests\TestCase;
use Tests\Unit\ReplayHeaderTest;

// the skins given by the levels of the achievements: reached, lost, linked to a level already reached
class AchievementSkinTest extends TestCase
{
    use RefreshDatabase, WithoutStarRewards;

    // the stats of a game of Bactery (as in AchievementTakeBackTest): no level
    private const NOTHING = ['k' => 50, 'm' => 25, 'w' => 20, 'b' => 5];

    // 70 stones (stones, level 1) and 0 bacteria (few_bacteria, levels 1 to 3)
    private const LEVELS = ['k' => 25, 'm' => 0, 'w' => 70, 'b' => 5];

    // 70 stones only
    private const STONES = ['k' => 0, 'm' => 25, 'w' => 70, 'b' => 5];

    private Game $game;

    private User $player;

    private SkinService $skins;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setSettings(SiteSettings::class, ['achievements_enabled' => true]);
        $this->setSettings(SkinSettings::class, ['enabled' => true]);
        $this->game = Game::factory()->create(['name' => 'Bactery']);
        $this->seed(AchievementsSeeder::class);
        $this->player = User::factory()->create(['kado_points' => 20000]);
        $this->skins = app(SkinService::class);
    }

    private function level(string $key, int $level = 1): AchievementLevel
    {
        return $this->game->achievements()->where('key', $key)->sole()->levels()->where('level', $level)->sole();
    }

    private function link(AchievementLevel $level, ?string $skin): AchievementLevel
    {
        $level->update(['skin' => $skin]);

        return $level;
    }

    private function countedRun(array $stats, ?Period $period = null): Run
    {
        $run = Run::factory()->for($this->game)->for($this->player)->create(['score' => 100, 'score_details' => $stats, 'replay' => ReplayHeaderTest::replay(1 | 64)]
            + ($period ? ['period_id' => $period->id] : []));
        app(AchievementService::class)->handleGameRunCompleted(new GameRunCompleted($this->player, $this->game, $run, $stats));

        return $run;
    }

    private function verifyWith(Run $run, array $stats): void
    {
        $this->fakeReplayVerifier(['ok' => true, 'score' => 100, 'frames' => 900, 'stats' => $stats]);
        app()->call([new VerifyRunReplay($run->id), 'handle']);
        $this->assertSame(RunFlagRule::STATS_MISMATCH, RunFlag::query()->where('run_id', $run->id)->sole()->rule);
    }

    private function reached(AchievementLevel $level, ?User $user = null, string $scope = 'lifetime', int $by = 0): User
    {
        $user ??= User::factory()->create();
        UserAchievementProgress::query()->create([
            'user_id' => $user->id,
            'achievement_id' => $level->achievement_id,
            'scope_key' => $scope,
            'current_value' => 1,
            'completed_level' => $level->level + $by,
        ]);

        return $user;
    }

    private function owns(string $skin, ?User $user = null): bool
    {
        return $this->skins->owns($user ?? $this->player, $skin);
    }

    private function worn(): ?string
    {
        return $this->player->fresh()->skin;
    }

    private function notifications(?User $user = null): int
    {
        return UserNotification::query()->where('user_id', ($user ?? $this->player)->id)->count();
    }

    // ---------------------------------------------------------------- reached, lost

    public function test_a_level_reached_gives_its_skin_with_its_points(): void
    {
        $level = $this->link($this->level('stones'), 'encre');
        $this->countedRun(self::NOTHING);
        $this->assertFalse($this->owns('encre'));

        $this->countedRun(self::LEVELS);
        $this->countedRun(self::LEVELS);

        $origin = UserSkin::query()->sole();
        $this->assertSame([$this->player->id, 'encre', SkinOrigin::ACHIEVEMENT, $level->id], [$origin->user_id, $origin->skin, $origin->origin, $origin->source_id]);
        $this->assertSame(1, $this->player->userPoints()->where('reason', KadoPointReason::ACHIEVEMENT->value)->where('source_id', $level->id)->count());
        // given, not worn
        $this->assertNull($this->worn());
        $this->assertSame(1, $this->notifications());
    }

    // (the levels without Kado points too)
    public function test_a_run_found_cheated_takes_the_skin_back_and_gives_it_again_once_restored(): void
    {
        $this->link($this->level('stones'), 'encre')->update(['reward' => 0]);
        $run = $this->countedRun(self::LEVELS);
        $this->skins->equip($this->player, 'encre');

        app(RunOutcome::class)->markCheated($run);
        $this->assertFalse($this->owns('encre'));
        $this->assertNull($this->worn());

        // told again, and up to him to wear it again
        app(RunOutcome::class)->clearCheat($run->fresh());
        $this->assertTrue($this->owns('encre'));
        $this->assertNull($this->worn());
        $this->assertSame(2, $this->notifications());
    }

    public function test_a_skin_removed_by_an_admin_does_not_come_back_with_a_run_restored(): void
    {
        $this->link($this->level('stones'), 'encre');
        $run = $this->countedRun(self::LEVELS);
        $this->skins->revoke($this->player, 'encre');

        app(RunOutcome::class)->markCheated($run);
        app(RunOutcome::class)->clearCheat($run->fresh());

        $this->assertFalse($this->owns('encre'));
        $this->assertSame(1, $this->notifications());
    }

    public function test_a_skin_given_by_two_levels_stays_until_both_are_lost(): void
    {
        $this->link($this->level('stones'), 'encre');
        $this->link($this->level('few_bacteria', 3), 'encre');
        $first = $this->countedRun(self::LEVELS);
        $this->skins->equip($this->player, 'encre');
        // told once
        $this->assertSame(1, $this->notifications());
        $second = $this->countedRun(self::STONES);

        app(RunOutcome::class)->markCheated($first);
        $this->assertSame('encre', $this->worn());

        app(RunOutcome::class)->markCheated($second);
        $this->assertNull($this->worn());
        $this->assertFalse($this->owns('encre'));
    }

    public function test_a_skin_also_bought_or_given_stays_when_the_level_is_lost(): void
    {
        $this->link($this->level('stones'), 'splash');
        $this->link($this->level('few_bacteria'), 'encre');
        $this->skins->buy($this->player, 'splash');
        $this->skins->grant($this->player, 'encre', User::factory()->create());
        $told = $this->notifications();
        $run = $this->countedRun(self::LEVELS);
        // nothing new for him
        $this->assertSame($told, $this->notifications());

        app(RunOutcome::class)->markCheated($run);

        $this->assertSame('splash', $this->worn());
        $this->assertTrue($this->owns('encre'));
    }

    public function test_a_level_lost_takes_back_the_skin_it_gave_before_its_link_was_changed(): void
    {
        $level = $this->link($this->level('stones'), 'encre');
        $run = $this->countedRun(self::LEVELS);
        $this->link($level, null);

        // the link removed takes nothing back by itself
        $this->assertTrue($this->owns('encre'));

        app(RunOutcome::class)->markCheated($run);
        $this->assertFalse($this->owns('encre'));
    }

    // the stats of the replay give the same level: as if nothing happened
    public function test_a_level_kept_by_a_corrected_run_keeps_its_skin_worn_and_quiet(): void
    {
        $this->link($this->level('stones'), 'encre');
        $this->link($this->level('few_bacteria'), 'chouquette');
        $run = $this->countedRun(self::LEVELS);
        $this->skins->equip($this->player, 'encre');
        $this->assertSame(2, $this->notifications());

        $this->verifyWith($run, self::STONES);

        $this->assertSame('encre', $this->worn());
        $this->assertSame(2, $this->notifications());
        // the level that is not kept loses it
        $this->assertFalse($this->owns('chouquette'));
    }

    public function test_a_corrected_run_that_loses_the_level_loses_the_skin(): void
    {
        $this->link($this->level('stones'), 'encre');
        $run = $this->countedRun(self::LEVELS);
        $this->skins->equip($this->player, 'encre');

        $this->verifyWith($run, self::NOTHING);

        $this->assertFalse($this->owns('encre'));
        $this->assertNull($this->worn());
    }

    // one progress by period, one skin: given by the first period that reaches the level. A run found cheated takes
    // nothing back from an achievement by period (its Kado points neither)
    public function test_an_achievement_by_period_gives_its_skin_once(): void
    {
        $achievement = Achievement::query()->create(['key' => 'period_games_played', 'category' => AchievementCategory::SEASONAL, 'progress_scope' => AchievementProgressScope::PER_PERIOD]);
        $achievement->levels()->create(['level' => 1, 'target' => 1, 'reward' => 10, 'skin' => 'encre']);
        [$first, $second] = [Period::factory()->create(), Period::factory()->create()];

        $run = $this->countedRun(self::NOTHING, $first);
        $this->countedRun(self::NOTHING, $second);

        $this->assertSame(2, UserAchievementProgress::query()->where('achievement_id', $achievement->id)->where('completed_level', 1)->count());
        $this->assertSame(1, UserSkin::query()->count());
        $this->assertSame(1, $this->notifications());

        app(RunOutcome::class)->markCheated($run);
        $this->assertTrue($this->owns('encre'));
    }

    public function test_with_the_skins_off_they_are_given_but_neither_announced_nor_shown(): void
    {
        $this->setSettings(SkinSettings::class, ['enabled' => false]);
        $this->link($this->level('stones'), 'encre');

        $this->countedRun(self::LEVELS);

        $this->assertTrue($this->owns('encre'));
        $this->assertSame(0, $this->notifications());
    }

    // ---------------------------------------------------------------- shown

    public function test_the_levels_show_their_skin_while_it_can_be_worn(): void
    {
        $this->link($this->level('stones'), 'encre');
        Sanctum::actingAs($this->player);
        $shown = fn () => collect($this->getJson('/api/achievements')->assertOk()->json('data.*.levels.*'))
            ->filter(fn (array $level) => $level['skin'] !== null)->map(fn (array $level) => [$level['title'], $level['skin']])->values()->all();

        $this->assertSame([[$this->level('stones')->title, 'encre']], $shown());

        $this->setSettings(SkinSettings::class, ['enabled' => false]);
        $this->assertSame([], $shown());

        $this->setSettings(SkinSettings::class, ['enabled' => true]);
        config(['kado.skins' => array_diff_key(config('kado.skins'), ['encre' => true])]);
        $this->assertSame([], $shown());
    }

    // ---------------------------------------------------------------- linked to a level already reached

    public function test_the_players_who_have_the_level_receive_the_skin_once(): void
    {
        $level = $this->link($this->level('stones'), 'encre');
        $has = $this->reached($level);
        $above = $this->reached($level, by: 1);
        $below = $this->reached($level, by: -1);
        $periods = $this->reached($level, scope: 'period:1');
        $this->reached($level, $periods, 'period:2');
        $other = $this->reached($this->level('few_bacteria'));

        $this->assertSame([$has->id, $above->id, $periods->id], $this->skins->receivers($level, 'encre')->orderBy('id')->pluck('id')->all());

        GiveLevelSkin::dispatch($level->id, 'encre');
        GiveLevelSkin::dispatch($level->id, 'encre');

        foreach ([$has, $above, $periods] as $player) {
            $this->assertTrue($this->owns('encre', $player));
            $this->assertSame(1, $this->notifications($player));
        }
        $this->assertFalse($this->owns('encre', $below));
        $this->assertFalse($this->owns('encre', $other));
        $this->assertSame(3, UserSkin::query()->count());
        $this->assertSame(0, $this->skins->receivers($level, 'encre')->count());
    }

    // a level deleted and created again has another id: the skin its admin removed does not come back with it
    public function test_the_players_whose_skin_was_removed_by_an_admin_do_not_receive_it(): void
    {
        $level = $this->link($this->level('stones'), 'encre');
        $this->reached($level, $this->player);
        $this->skins->grant($this->player, 'encre', $level);
        $this->skins->revoke($this->player, 'encre');
        $level->delete();
        $again = $level->replicate();
        $again->save();

        GiveLevelSkin::dispatch($level->id, 'encre');
        GiveLevelSkin::dispatch($again->id, 'encre');

        $this->assertFalse($this->owns('encre'));
        $this->assertSame(0, $this->skins->receivers($again, 'encre')->count());
    }

    public function test_a_player_who_bought_the_skin_keeps_it_and_is_not_told(): void
    {
        $level = $this->link($this->level('stones'), 'splash');
        $this->reached($level, $this->player);
        $this->skins->buy($this->player, 'splash');

        GiveLevelSkin::dispatch($level->id, 'splash');

        $this->assertSame(2, UserSkin::query()->where('user_id', $this->player->id)->count());
        $this->assertSame(0, $this->notifications());
        $this->assertSame('splash', $this->worn());
    }

    // part by part, the next job after the last player of this one; stopped when the link changed meanwhile
    public function test_the_gifts_are_done_part_by_part(): void
    {
        $level = $this->link($this->level('stones'), 'encre');
        $players = [$this->reached($level), $this->reached($level), $this->reached($level)];

        $last = $this->skins->giveToReceivers($level, 'encre', 0, 2);
        $this->assertSame($players[1]->id, $last);
        $this->assertSame(2, UserSkin::query()->count());
        $this->assertNull($this->skins->giveToReceivers($level, 'encre', $last, 2));
        $this->assertSame(3, UserSkin::query()->count());

        $late = $this->reached($level);
        $this->link($level, 'lave');
        GiveLevelSkin::dispatch($level->id, 'encre');
        $this->assertFalse($this->owns('encre', $late));
        // those who have the first one keep it
        $this->assertTrue($this->owns('encre', $players[0]));
    }

    // a skin withdrawn from the catalogue gives nothing: the job must still end
    public function test_the_job_goes_on_after_a_full_part(): void
    {
        Queue::fake();
        $level = $this->link($this->level('stones'), 'encre');
        $last = null;
        foreach (User::factory()->count(GiveLevelSkin::PLAYERS_BY_JOB + 1)->create() as $index => $user) {
            $this->reached($level, $user);
            $last = $index === GiveLevelSkin::PLAYERS_BY_JOB - 1 ? $user->id : $last;
        }
        config(['kado.skins' => array_diff_key(config('kado.skins'), ['encre' => true])]);

        (new GiveLevelSkin($level->id, 'encre'))->handle($this->skins);
        Queue::assertPushed(GiveLevelSkin::class, fn (GiveLevelSkin $job) => $job->afterUserId === $last);

        (new GiveLevelSkin($level->id, 'encre', $last))->handle($this->skins);
        Queue::assertPushedTimes(GiveLevelSkin::class, 1);
    }
}
