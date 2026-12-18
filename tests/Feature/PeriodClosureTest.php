<?php

namespace Tests\Feature;

use App\Events\PeriodStarted;
use App\Models\Clan;
use App\Models\ClanMission;
use App\Models\ClanMissionStep;
use App\Models\Game;
use App\Models\Period;
use App\Models\User;
use App\Models\UserStar;
use App\Services\ClanPeriodService;
use App\Services\DailyRankingService;
use App\Services\PeriodClosure;
use App\Services\PoidsPlumeService;
use App\Settings\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\EnablesClans;
use Tests\TestCase;

// the close of a period (PeriodClosure): by the command every hour, and by the debug tool
class PeriodClosureTest extends TestCase
{
    use EnablesClans, RefreshDatabase;

    // a period of two weeks from a Monday, its end at the end of the second Sunday
    private function periodEndingAt(string $sunday): Period
    {
        $end = now()->parse($sunday)->endOfDay();

        return Period::factory()->create(['start_at' => $end->copy()->subDays(Period::DAYS_PER_PERIOD)->startOfDay(), 'end_at' => $end]);
    }

    public function test_the_hourly_command_closes_a_period_only_once_it_is_over(): void
    {
        $period = $this->periodEndingAt('2026-12-20');

        $this->travelTo('2026-12-20 23:00:00');
        $this->artisan('kado:prepare-new-period')->assertSuccessful();
        $this->assertSame(1, Period::query()->count());

        $this->travelTo('2026-12-21 00:00:05');
        $this->artisan('kado:prepare-new-period')->assertSuccessful();
        $next = Period::current()->firstOrFail();
        $this->assertSame(['2026-12-21 00:00:00', '2027-01-03 23:59:59'], [$next->start_at->toDateTimeString(), $next->end_at->toDateTimeString()]);
        $this->assertTrue(app(PeriodClosure::class)->isClosed($period->fresh()));

        // the next hour: nothing more
        $this->travelTo('2026-12-21 01:00:05');
        $this->artisan('kado:prepare-new-period')->assertSuccessful();
        $this->assertSame(2, Period::query()->count());
    }

    // a period whose end was moved (the admin): the next one starts after it, and ends on the Sunday as always
    public function test_the_next_period_never_starts_before_the_end_of_the_closed_one(): void
    {
        $period = $this->periodEndingAt('2026-12-20');
        $period->update(['end_at' => '2026-12-23 23:59:59']);

        $this->travelTo('2026-12-24 00:00:05');
        $this->artisan('kado:prepare-new-period')->assertSuccessful();

        $next = Period::current()->firstOrFail();
        $this->assertSame(['2026-12-24 00:00:00', '2027-01-03 23:59:59'], [$next->start_at->toDateTimeString(), $next->end_at->toDateTimeString()]);
    }

    // one run by hand while the schedule closes: it does nothing
    public function test_two_closes_never_run_at_once(): void
    {
        $this->periodEndingAt('2026-12-20');
        $this->travelTo('2026-12-21 00:00:05');
        $lock = Cache::lock('kado:prepare-new-period', 60);
        $lock->get();

        $this->artisan('kado:prepare-new-period')->assertSuccessful();
        $this->assertSame(1, Period::query()->count());

        $lock->release();
        $this->artisan('kado:prepare-new-period')->assertSuccessful();
        $this->assertSame(2, Period::query()->count());
    }

    // a reward that failed is given at the next hour, the others are not given again
    public function test_a_reward_that_failed_is_given_again_at_the_next_hour(): void
    {
        $period = $this->periodEndingAt('2026-12-20');
        $this->travelTo('2026-12-21 00:00:05');
        Exceptions::fake();
        $this->mock(PoidsPlumeService::class)->shouldReceive('closePeriod')->once();
        $this->mock(DailyRankingService::class)->shouldReceive('closePeriod')->once();
        $clans = $this->mock(ClanPeriodService::class);
        $clans->shouldReceive('closePeriod')->once()->andThrow(new \RuntimeException('close failed'));

        $this->artisan('kado:prepare-new-period')->assertFailed();

        Exceptions::assertReported(fn (\RuntimeException $e) => $e->getMessage() === 'close failed');
        $this->assertSame(['leagues', 'poids_plume', 'daily_ranking', 'stars'], array_keys($period->fresh()->closed_steps));

        $clans->shouldReceive('closePeriod')->once();
        $this->travelTo('2026-12-21 01:00:05');
        $this->artisan('kado:prepare-new-period')->assertSuccessful();

        $this->assertTrue(app(PeriodClosure::class)->isClosed($period->fresh()));
        $this->assertSame(2, Period::query()->count());
    }

    // the stars of the period are paid at its close, after the other rewards
    public function test_the_close_pays_the_stars_of_the_period(): void
    {
        $period = $this->periodEndingAt('2026-12-20');
        $this->setSettings(SiteSettings::class, ['star_reward_green' => 1, 'star_reward_orange' => 2, 'star_reward_red' => 4, 'star_reward_purple' => 8]);
        $player = User::factory()->create(['kado_points' => 0]);
        UserStar::query()->create(['user_id' => $player->id, 'period_id' => $period->id, 'green_stars' => 2, 'orange_stars' => 1, 'red_stars' => 1]);

        $this->travelTo('2026-12-21 00:00:05');
        $this->artisan('kado:prepare-new-period')->assertSuccessful();

        $this->assertSame(2 * 1 + 2 + 4, (int) $player->fresh()->kado_points);
        $this->assertSame('stars', array_key_last($period->fresh()->closed_steps));
        $this->assertTrue(app(PeriodClosure::class)->isClosed($period->fresh()));
    }

    // an active mission whose timer has not expired is skipped (no penalty), one whose timer expired is failed
    public function test_an_active_mission_still_running_at_close_is_skipped_not_failed(): void
    {
        $period = $this->periodEndingAt('2026-12-20');
        $clan = Clan::factory()->withLeader()->create();
        $game = Game::factory()->create();

        $stillRunning = ClanMission::query()->create([
            'clan_id' => $clan->id, 'period_id' => $period->id, 'number' => 1,
            'status' => ClanMission::ACTIVE, 'expires_at' => now()->addHours(2),
        ]);
        ClanMissionStep::query()->create([
            'clan_mission_id' => $stillRunning->id, 'game_id' => $game->id, 'target_score' => 5000,
        ]);

        $expired = ClanMission::query()->create([
            'clan_id' => $clan->id, 'period_id' => $period->id, 'number' => 2,
            'status' => ClanMission::ACTIVE, 'expires_at' => now()->subMinute(),
        ]);
        ClanMissionStep::query()->create([
            'clan_mission_id' => $expired->id, 'game_id' => $game->id, 'target_score' => 5000,
        ]);

        app(ClanPeriodService::class)->closePeriod($period);

        $this->assertSame(ClanMission::SKIPPED, $stillRunning->fresh()->status);
        $this->assertSame(0, $stillRunning->fresh()->points);

        $this->assertSame(ClanMission::FAILED, $expired->fresh()->status);
    }

    // the debug tool closes now, the same way: the next period current once the leagues are closed, the pages told
    public function test_the_debug_tool_closes_the_period_like_the_command(): void
    {
        config(['kado.debug_tools' => true]);
        $period = Period::factory()->create(['start_at' => now()->subDay(), 'end_at' => now()->addDays(12)]);
        Sanctum::actingAs(User::factory()->create(['is_admin' => true]));
        Event::fake([PeriodStarted::class]);

        $this->postJson('/api/debug/clans/end-period')->assertOk();

        $this->assertTrue($period->fresh()->isOver());
        $this->assertTrue(app(PeriodClosure::class)->isClosed($period->fresh()));
        $this->travel(1)->seconds();
        $this->assertNotSame($period->id, Period::current()->firstOrFail()->id);
        Event::assertDispatched(PeriodStarted::class);
    }
}
