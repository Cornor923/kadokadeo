<?php

namespace Tests\Feature;

use App\Enums\KadoPointReason;
use App\Jobs\VerifyRunReplay;
use App\Models\Achievement;
use App\Models\AchievementLevel;
use App\Models\EtwinProgressState;
use App\Models\Game;
use App\Models\League;
use App\Models\LeagueMembership;
use App\Models\LeaguePromotion;
use App\Models\Period;
use App\Models\Run;
use App\Models\User;
use App\Models\UserAchievementProgress;
use App\Models\UserNotification;
use App\Services\ModerationService;
use App\Services\PeriodClosure;
use App\Services\ProgressSender;
use App\Services\RunOutcome;
use App\Services\SkinService;
use App\Settings\SiteSettings;
use App\Settings\SkinSettings;
use Database\Seeders\AchievementsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\WithoutStarRewards;
use Tests\TestCase;
use Tests\Unit\ReplayHeaderTest;

// the achievements of the site (App\Achievements\Rules\Site): the different games where the player had a star, or reached the
// Paradise league. Their levels are at 1, 2 and 3 games here
class SiteAchievementsTest extends TestCase
{
    use RefreshDatabase, WithoutStarRewards;

    private const GREEN = 15;

    private const RED = 35;

    private Period $period;

    private User $player;

    /** @var list<Game> */
    private array $games;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setSettings(SiteSettings::class, ['achievements_enabled' => true]);
        $this->period = Period::factory()->create(['start_at' => now()->subDay()->startOfDay(), 'end_at' => now()->addDays(12)->endOfDay(), 'closed_steps' => null]);
        $this->player = User::factory()->create(['kado_points' => 0]);
        $this->games = Game::factory()->count(4)->create(['stars' => [10, 20, 30], 'is_active' => true])->all();
        $this->seed(AchievementsSeeder::class);
        foreach (Achievement::query()->whereNull('game_id')->get() as $achievement) {
            foreach ($achievement->levels as $level) {
                $level->update(['target' => $level->level]);
            }
        }
    }

    private function finish(int $score, int $game = 0, ?Period $period = null, ?User $player = null): array
    {
        $run = Run::factory()->for($player ?? $this->player)->for($this->games[$game])->for($period ?? $this->period)
            ->create(['score' => null, 'completed_at' => null]);
        $updates = app(RunOutcome::class)->finish($run, ['run_id' => $run->id, 'score' => $score, 'timestamp' => now()->timestamp])['achievement_updates'];

        return [$run->fresh(), $updates];
    }

    // played before the achievements of the site
    private function finishBefore(int $score, int $game = 0): Run
    {
        $this->setSettings(SiteSettings::class, ['achievements_enabled' => false]);
        [$run] = $this->finish($score, $game);
        $this->setSettings(SiteSettings::class, ['achievements_enabled' => true]);

        return $run;
    }

    private function promote(int $game, int $level = 5, ?User $player = null): void
    {
        LeaguePromotion::query()->create([
            'period_id' => Period::factory()->create()->id,
            'next_period_id' => $this->period->id,
            'game_id' => $this->games[$game]->id,
            'user_id' => ($player ?? $this->player)->id,
            'from_league_id' => $this->league($level - 1)->id,
            'to_league_id' => $this->league($level)->id,
            'rank_position' => 1,
            'score' => 500,
            'promotion_slots' => 1,
            'active_players_count' => 3,
            'promotion_reward' => 0,
        ]);
    }

    private function league(int $level): League
    {
        return League::query()->where('level', $level)->firstOrFail();
    }

    private function level(string $key, int $level): AchievementLevel
    {
        return AchievementLevel::query()->where('level', $level)->whereHas('achievement', fn ($query) => $query->whereNull('game_id')->where('key', $key))->sole();
    }

    /** @return array{int, int} the games counted and the level */
    private function progress(string $key, ?User $player = null): array
    {
        $progress = UserAchievementProgress::query()
            ->where('user_id', ($player ?? $this->player)->id)
            ->where('achievement_id', $this->level($key, 1)->achievement_id)
            ->first();

        return [$progress->current_value ?? 0, $progress->completed_level ?? 0];
    }

    private function points(?User $player = null): int
    {
        return (int) ($player ?? $this->player)->fresh()->kado_points;
    }

    public function test_a_red_star_counts_in_the_three_colours(): void
    {
        [, $updates] = $this->finish(self::RED);

        $this->assertSame([1, 1], $this->progress('green_stars'));
        $this->assertSame([1, 1], $this->progress('orange_stars'));
        $this->assertSame([1, 1], $this->progress('red_stars'));
        $this->assertSame(300, $this->points());
        // the banner at the end of the run
        $this->assertEqualsCanonicalizing(['green_stars', 'orange_stars', 'red_stars'], array_column($updates, 'achievement_key'));
        $this->assertSame([null], array_values(array_unique(array_column($updates, 'game_key'))));
        $level = $updates[0]['newly_unlocked_levels']->resolve()[0];
        $this->assertStringEndsWith("/gfx/achievements/levels/site/{$updates[0]['achievement_key']}-1.png", $level['icon']);
        $this->assertFileExists(public_path(parse_url($level['icon'], PHP_URL_PATH)));
    }

    public function test_the_same_game_counts_once_over_the_periods_and_the_runs(): void
    {
        $this->finish(self::GREEN);
        $this->finish(self::GREEN);
        $this->finish(self::GREEN, period: Period::factory()->create(['start_at' => now()->subDays(20), 'end_at' => now()->subDays(8)]));
        $this->assertSame([1, 1], $this->progress('green_stars'));

        $this->finish(self::GREEN, 1);
        $this->finish(5, 2);

        $this->assertSame([2, 2], $this->progress('green_stars'));
        $this->assertSame([0, 0], $this->progress('orange_stars'));
        $this->assertSame(600, $this->points());
    }

    public function test_a_closed_game_still_counts(): void
    {
        $this->finishBefore(self::GREEN);
        $this->games[0]->update(['is_active' => false]);

        $this->finish(self::GREEN, 1);

        $this->assertSame([2, 2], $this->progress('green_stars'));
    }

    // most of the runs: the game is counted already
    public function test_a_run_on_a_game_already_counted_does_not_read_the_history(): void
    {
        $this->finish(self::RED);
        DB::enableQueryLog();

        $this->finish(self::RED);

        $this->assertSame([], array_values(array_filter(array_column(DB::getQueryLog(), 'query'), fn (string $sql) => str_contains($sql, 'distinct') && str_contains($sql, 'game_period_stars'))));
    }

    public function test_a_run_found_cheated_takes_back_the_levels_with_their_skin_and_a_cheat_cleared_gives_them_back(): void
    {
        $this->setSettings(SkinSettings::class, ['enabled' => true]);
        $this->level('green_stars', 2)->update(['skin' => 'encre']);
        $this->finish(self::GREEN);
        [$run] = $this->finish(self::GREEN, 1);
        $this->assertSame(600, $this->points());
        $this->assertTrue(app(SkinService::class)->owns($this->player, 'encre'));

        app(RunOutcome::class)->markCheated($run);

        $this->assertSame([1, 1], $this->progress('green_stars'));
        $this->assertSame(100, $this->points());
        $this->assertSame(-500, (int) $this->player->userPoints()->where('reason', KadoPointReason::ACHIEVEMENT_TAKEN_BACK->value)->sum('delta'));
        $this->assertFalse(app(SkinService::class)->owns($this->player, 'encre'));

        app(RunOutcome::class)->markCheated($run->fresh());
        $this->assertSame(100, $this->points());

        app(RunOutcome::class)->clearCheat($run->fresh());

        $this->assertSame([2, 2], $this->progress('green_stars'));
        $this->assertSame(600, $this->points());
        $this->assertTrue(app(SkinService::class)->owns($this->player, 'encre'));
    }

    public function test_a_deleted_run_then_restored(): void
    {
        [$run] = $this->finish(self::RED);

        app(RunOutcome::class)->delete($run);
        $this->assertSame([0, 0], $this->progress('red_stars'));
        $this->assertSame(0, $this->points());

        app(RunOutcome::class)->restore($run->fresh());
        $this->assertSame([1, 1], $this->progress('red_stars'));
        $this->assertSame(300, $this->points());

        app(RunOutcome::class)->delete($run->fresh(), force: true);
        $this->assertSame(0, $this->points());
    }

    public function test_a_level_stays_when_another_run_has_the_star(): void
    {
        $this->finish(self::GREEN, period: Period::factory()->create(['start_at' => now()->subDays(20), 'end_at' => now()->subDays(8)]));
        [$run] = $this->finish(self::RED);

        app(RunOutcome::class)->markCheated($run);

        $this->assertSame([1, 1], $this->progress('green_stars'));
        $this->assertSame([0, 0], $this->progress('orange_stars'));
        $this->assertSame([0, 0], $this->progress('red_stars'));
        $this->assertSame(100, $this->points());
    }

    // its stats are read from its replay instead: its score, so its star, is the same
    public function test_a_run_whose_stats_are_corrected_keeps_its_game(): void
    {
        $game = Game::factory()->create(['name' => 'Bactery', 'stars' => [10, 20, 30]]);
        $this->games[] = $game;
        $this->seed(AchievementsSeeder::class);
        $this->level('green_stars', 1)->update(['target' => 1]);
        $run = Run::factory()->for($this->player)->for($game)->for($this->period)->create(['score' => null, 'completed_at' => null]);
        app(RunOutcome::class)->finish($run, ['run_id' => $run->id, 'score' => self::GREEN, 'data' => ['k' => 25, 'm' => 0, 'w' => 70, 'b' => 5], 'replay' => ReplayHeaderTest::replay(1 | 64)]);
        $paid = fn () => $this->player->userPoints()->where('source_id', (string) $this->level('green_stars', 1)->id)->pluck('delta')->all();
        $this->assertSame([100], $paid());
        $this->fakeReplayVerifier(['ok' => true, 'score' => self::GREEN, 'frames' => 900, 'stats' => ['k' => 50, 'm' => 25, 'w' => 20, 'b' => 5]]);

        app()->call([new VerifyRunReplay($run->id), 'handle']);

        $this->assertSame([1, 1], $this->progress('green_stars'));
        $this->assertSame([100], $paid());
    }

    // two promotions to the Paradise league at the same close, of a player who had one
    public function test_the_promotions_of_several_games_at_the_same_close(): void
    {
        $this->promote(0);
        $this->promote(3, 4);
        $others = User::factory()->count(2)->create();
        foreach ([1, 2] as $game) {
            foreach ([$this->player, ...$others] as $index => $user) {
                LeagueMembership::factory()->for($user)->for($this->period)->for($this->games[$game])->for($this->league(4), 'league')->create();
                Run::factory()->for($this->period)->for($this->games[$game])->for($user)->for($this->league(4), 'league')->create(['score' => 1000 - $index * 10]);
            }
        }

        app(PeriodClosure::class)->close($this->period, now()->addDays(13), now()->addDays(26));

        $this->assertSame(3, LeaguePromotion::query()->where('user_id', $this->player->id)->where('to_league_id', $this->league(5)->id)->count());
        $this->assertSame([3, 3], $this->progress('paradise_league'));
        $this->assertSame(12500, (int) $this->player->userPoints()->where('reason', KadoPointReason::ACHIEVEMENT->value)->sum('delta'));
        $this->assertSame([0, 0], $this->progress('paradise_league', $others[0]));
    }

    public function test_the_history_fills_the_achievements_once_without_a_notification(): void
    {
        $this->setSettings(SkinSettings::class, ['enabled' => true]);
        $this->level('red_stars', 1)->update(['skin' => 'encre']);
        $this->finishBefore(self::RED);
        $this->finishBefore(self::GREEN, 1);
        $this->promote(2);
        $other = User::factory()->create(['kado_points' => 0]);
        $this->promote(2, player: $other);
        $this->assertSame(0, $this->points());

        $this->artisan('kado:achievements:fill-site', ['--dry-run' => true])->expectsOutput('2 joueur(s) à remplir.')->assertSuccessful();
        $this->assertSame(0, $this->points());
        $this->artisan('kado:achievements:fill-site')->expectsOutput('6 palier(s) atteint(s), 1800 points Kado donnés, 0 joueur(s) en échec.')->assertSuccessful();

        $this->assertSame([2, 2], $this->progress('green_stars'));
        $this->assertSame([1, 1], $this->progress('red_stars'));
        $this->assertSame([1, 1], $this->progress('paradise_league'));
        // green 100 + 500, orange 100, red 100, Paradise 500
        $this->assertSame(1300, $this->points());
        $this->assertSame(500, $this->points($other));
        $this->assertTrue(app(SkinService::class)->owns($this->player, 'encre'));
        $this->assertSame(0, UserNotification::query()->count());

        $this->artisan('kado:achievements:fill-site')->expectsOutput('0 palier(s) atteint(s), 0 points Kado donnés, 0 joueur(s) en échec.')->assertSuccessful();
        $this->assertSame(1300, $this->points());
    }

    // between the deployment and the fill: the first star of the player counts his whole history
    public function test_a_level_paid_by_a_run_is_not_paid_again_by_the_fill(): void
    {
        $this->finishBefore(self::GREEN);
        $this->finish(self::GREEN, 1);
        $this->assertSame(600, $this->points());

        $this->artisan('kado:achievements:fill-site')->assertSuccessful();

        $this->assertSame(600, $this->points());
    }

    // the levels filled are the past of the players: App\Services\ProgressSender imports them silently
    public function test_the_fill_is_not_told_by_eternaltwin(): void
    {
        $this->finishBefore(self::GREEN);
        EtwinProgressState::current()->fill(['imported_keys' => ['alchimie.stars', 'site.green_stars']])->save();

        $this->artisan('kado:achievements:fill-site')->assertSuccessful();

        $this->assertSame(['alchimie.stars'], EtwinProgressState::current()->imported_keys);
        $this->assertTrue(app(ProgressSender::class)->lock()->get());
    }

    public function test_nothing_is_filled_while_the_achievements_are_off_and_nothing_is_lost(): void
    {
        $this->setSettings(SiteSettings::class, ['achievements_enabled' => false]);
        $this->finish(self::GREEN);
        $this->promote(1);
        $this->artisan('kado:achievements:fill-site')->assertFailed();
        $this->assertSame([0, 0], [UserAchievementProgress::query()->count(), $this->points()]);

        $this->setSettings(SiteSettings::class, ['achievements_enabled' => true]);
        $this->artisan('kado:achievements:fill-site')->assertSuccessful();

        $this->assertSame([[1, 1], [1, 1]], [$this->progress('green_stars'), $this->progress('paradise_league')]);
    }

    public function test_the_fill_is_refused_during_a_close_or_without_the_achievements(): void
    {
        $this->finishBefore(self::GREEN);
        $lock = app(PeriodClosure::class)->lock();
        $lock->get();
        $this->artisan('kado:achievements:fill-site')->assertFailed();
        $lock->release();

        $this->level('red_stars', 1)->achievement->update(['is_active' => false]);
        $this->artisan('kado:achievements:fill-site')->assertFailed();

        $this->assertSame(0, $this->points());
    }

    public function test_a_run_found_cheated_after_the_fill_is_taken_back_too(): void
    {
        $run = $this->finishBefore(self::GREEN);
        $this->artisan('kado:achievements:fill-site')->assertSuccessful();

        app(RunOutcome::class)->markCheated($run);

        $this->assertSame([0, 0], $this->progress('green_stars'));
        $this->assertSame(0, $this->points());
    }

    // « Réinitialiser ligues et points Kado » deletes the promotions, not what they reached
    public function test_the_reset_of_the_leagues_loses_no_level_even_with_a_run_found_cheated_later(): void
    {
        $this->promote(0);
        $this->promote(1);
        $this->finishBefore(self::GREEN, 2);
        [$cheated] = $this->finish(self::GREEN, 3);
        $this->artisan('kado:achievements:fill-site')->assertSuccessful();
        $this->assertSame([2, 2], $this->progress('paradise_league'));

        $this->artisan('kado:reset-leagues-and-points')->assertSuccessful();
        $this->assertSame(0, LeaguePromotion::query()->count());
        app(RunOutcome::class)->markCheated($cheated);
        $this->artisan('kado:achievements:fill-site')->assertSuccessful();

        $this->assertSame([2, 2], $this->progress('paradise_league'));
        $this->assertSame([1, 1], $this->progress('green_stars'));
        // (the level of the cheated run only, as the levels of the games)
        $this->assertSame(-500, $this->points());

        // the games of before the reset still count: the third one reaches the next level
        $this->promote(1);
        $this->promote(2);
        $this->artisan('kado:achievements:fill-site')->assertSuccessful();
        $this->assertSame([3, 3], $this->progress('paradise_league'));
    }

    // the stars go with the scores, the levels stay (as the points of the contracts): a run of one game found cheated later
    // does not take the other games
    public function test_the_scores_of_a_player_deleted_by_the_admin_take_no_level_back(): void
    {
        $this->finish(self::GREEN);
        $this->finish(self::GREEN, 1);
        app(ModerationService::class)->deleteScores($this->player);
        $this->assertSame([2, 2], $this->progress('green_stars'));

        [$run] = $this->finish(self::GREEN, 2);
        app(RunOutcome::class)->markCheated($run);

        $this->assertSame([2, 2], $this->progress('green_stars'));
        $this->assertSame(600, $this->points());
    }

    public function test_the_api_gives_the_achievements_without_a_game_and_the_progress_of_the_profile(): void
    {
        $this->finish(self::GREEN);
        Sanctum::actingAs($this->player);

        $achievements = collect($this->getJson('/api/achievements')->assertOk()->json('data'));
        $this->assertCount(4, $achievements);
        $this->assertSame([null], $achievements->pluck('game')->unique()->all());
        $this->assertSame('Obtenir l\'étoile verte sur 1 jeux différents.', $achievements->firstWhere('id', $this->level('green_stars', 1)->achievement_id)['levels'][0]['description']);

        $profile = collect($this->getJson("/api/users/{$this->player->etwin_id}")->assertOk()->json('achievements'));
        $this->assertEquals(
            ['achievement_id' => $this->level('green_stars', 1)->achievement_id, 'current_value' => 1, 'completed_level' => 1],
            $profile->firstWhere('achievement_id', $this->level('green_stars', 1)->achievement_id),
        );
    }
}
