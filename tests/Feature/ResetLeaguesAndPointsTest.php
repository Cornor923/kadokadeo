<?php

namespace Tests\Feature;

use App\Enums\KadoPointReason;
use App\Filament\Widgets\MaintenanceActions;
use App\Models\Game;
use App\Models\League;
use App\Models\LeagueMembership;
use App\Models\LeaguePromotion;
use App\Models\Period;
use App\Models\Run;
use App\Models\User;
use App\Services\KadoLedger;
use App\Services\LeagueService;
use App\Services\PeriodClosure;
use App\Services\PeriodSummaryService;
use App\Services\Rankings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

// « Réinitialiser ligues et points Kado » (kado:reset-leagues-and-points): everybody starts again from the beginner
// league and 0 Kado points, in the middle of a period (the launch of the clans)
class ResetLeaguesAndPointsTest extends TestCase
{
    use RefreshDatabase;

    private Period $closed;

    private Period $current;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-01-01 09:00:00');
        $this->closed = Period::factory()->create([
            'start_at' => '2026-12-14 00:00:00',
            'end_at' => '2026-12-27 23:59:59',
            'closed_steps' => array_fill_keys(PeriodClosure::STEPS, '2026-12-28T00:00:05+00:00'),
        ]);
        $this->current = Period::factory()->create(['start_at' => '2026-12-28 00:00:00', 'end_at' => '2027-01-10 23:59:59']);
    }

    private function league(int $level): League
    {
        return League::query()->where('level', $level)->firstOrFail();
    }

    public function test_every_player_goes_back_to_the_beginner_league(): void
    {
        $game = Game::factory()->create();
        // in the period, and only in the closed one (his league of then is still his current one)
        $playing = User::factory()->create();
        $away = User::factory()->create();
        LeagueMembership::factory()->for($playing)->for($this->current)->for($game)->for($this->league(4), 'league')->create();
        LeagueMembership::factory()->for($away)->for($this->closed)->for($game)->for($this->league(5), 'league')->create();

        $this->artisan('kado:reset-leagues-and-points')->assertSuccessful();

        $leagues = app(LeagueService::class);
        $this->assertSame(1, $leagues->leagueFor($playing, $this->current, [$game])[$game->id]->level);
        $this->assertSame(1, $leagues->leagueFor($away, $this->current, [$game])[$game->id]->level);
    }

    // the runs already played in the period are ranked in the beginner league, the one still played ends there
    public function test_the_runs_of_the_period_are_ranked_in_the_beginner_league(): void
    {
        $game = Game::factory()->create();
        $gold = $this->league(3);
        [$first, $second] = User::factory()->count(2)->create();
        foreach ([$first, $second] as $user) {
            LeagueMembership::factory()->for($user)->for($this->current)->for($game)->for($gold, 'league')->create();
        }
        Run::factory()->for($this->current)->for($game)->for($first)->for($gold, 'league')->create(['score' => 200]);
        Run::factory()->for($this->current)->for($game)->for($second)->for($gold, 'league')->create(['score' => 100]);
        $playing = Run::factory()->for($this->current)->for($game)->for($second)->for($gold, 'league')->create(['score' => null, 'completed_at' => null]);
        $rankings = app(Rankings::class);
        $this->assertSame([$gold->id], $rankings->promotions($game, $this->current->id)->keys()->all());

        $this->artisan('kado:reset-leagues-and-points')->assertSuccessful();

        $beginner = $this->league(1);
        $this->assertSame([$beginner->id], $rankings->promotions($game, $this->current->id)->keys()->all());
        $best = $rankings->bestRunsOf($second, $this->current->id)->first();
        $this->assertSame([$beginner->id, 2], [(int) $best->league_id, (int) $best->league_rank]);
        $this->assertSame($beginner->id, $playing->fresh()->league_id);
    }

    // the promotions of the closed periods are forgotten: their points are gone too
    public function test_the_promotions_of_the_last_period_are_deleted(): void
    {
        $player = User::factory()->create();
        LeaguePromotion::query()->create([
            'period_id' => $this->closed->id,
            'next_period_id' => $this->current->id,
            'game_id' => Game::factory()->create()->id,
            'user_id' => $player->id,
            'from_league_id' => $this->league(1)->id,
            'to_league_id' => $this->league(2)->id,
            'rank_position' => 1,
            'score' => 500,
            'promotion_slots' => 1,
            'active_players_count' => 3,
            'promotion_reward' => 100,
        ]);
        $this->assertCount(1, app(PeriodSummaryService::class)->summary($player, $this->closed)['promotions']);

        $this->artisan('kado:reset-leagues-and-points')->assertSuccessful();

        $this->assertCount(0, app(PeriodSummaryService::class)->summary($player, $this->closed)['promotions']);
    }

    // every balance at 0, the ones below 0 too, and their history deleted
    public function test_every_player_has_0_kado_points_again(): void
    {
        $ledger = app(KadoLedger::class);
        $admin = User::factory()->create();
        [$rich, $owing] = User::factory()->count(2)->create();
        $ledger->credit($rich, 1200, KadoPointReason::ADMIN_ADJUSTMENT, $admin, $this->closed->id);
        $ledger->spend($rich, 300, KadoPointReason::THEME_PURCHASE, ['theme', 'karbon'], $this->current->id);
        $ledger->debit($owing, 50, KadoPointReason::ADMIN_ADJUSTMENT, $admin, $this->current->id);

        $this->artisan('kado:reset-leagues-and-points')->assertSuccessful();

        foreach ([$rich, $owing] as $player) {
            $this->assertSame(0, $player->fresh()->kado_points);
            $this->assertSame(0, $player->userPoints()->count());
        }
    }

    // a reward of the close done again after the reset would be paid twice (paid once by source: its row is gone)
    public function test_it_is_refused_while_the_last_close_is_not_complete(): void
    {
        $this->closed->update(['closed_steps' => array_fill_keys(['leagues', 'poids_plume', 'clans'], '2026-12-28T00:00:05+00:00')]);
        $player = User::factory()->create();
        app(KadoLedger::class)->credit($player, 100, KadoPointReason::ADMIN_ADJUSTMENT, $player, $this->current->id);

        $this->artisan('kado:reset-leagues-and-points')->assertFailed();

        $this->assertSame(100, $player->fresh()->kado_points);
    }

    // the period is over and not closed yet (the close of the next hour): the reset would come before its rewards
    public function test_it_is_refused_while_no_period_is_open(): void
    {
        $this->travelTo('2027-01-11 00:00:30');
        $player = User::factory()->create();
        app(KadoLedger::class)->credit($player, 100, KadoPointReason::ADMIN_ADJUSTMENT, $player, $this->current->id);

        $this->artisan('kado:reset-leagues-and-points')->assertFailed();

        $this->assertSame(100, $player->fresh()->kado_points);
    }

    // a second click: the same state
    public function test_running_it_again_changes_nothing_more(): void
    {
        $game = Game::factory()->create();
        $player = User::factory()->create();
        LeagueMembership::factory()->for($player)->for($this->current)->for($game)->for($this->league(2), 'league')->create();
        Run::factory()->for($this->current)->for($game)->for($player)->for($this->league(2), 'league')->create(['score' => 100]);

        $this->artisan('kado:reset-leagues-and-points')->assertSuccessful();
        $this->artisan('kado:reset-leagues-and-points')->assertSuccessful();

        $best = app(Rankings::class)->bestRunsOf($player, $this->current->id)->first();
        $this->assertSame([$this->league(1)->id, 1], [(int) $best->league_id, (int) $best->league_rank]);
        $this->assertSame(1, LeagueMembership::query()->count());
        $this->assertSame(0, $player->fresh()->kado_points);
    }

    // the button of the admin dashboard
    public function test_the_admin_resets_from_the_dashboard(): void
    {
        $player = User::factory()->create();
        app(KadoLedger::class)->credit($player, 100, KadoPointReason::ADMIN_ADJUSTMENT, $player, $this->current->id);

        Livewire::actingAs(User::factory()->create(['is_admin' => true]))
            ->test(MaintenanceActions::class)
            ->call('resetLeaguesAndPoints')
            ->assertNotified('Ligues et points Kado réinitialisés.');

        $this->assertSame(0, $player->fresh()->kado_points);
    }

    public function test_the_dashboard_tells_why_the_reset_was_refused(): void
    {
        $this->travelTo('2027-01-11 00:00:30');

        Livewire::actingAs(User::factory()->create(['is_admin' => true]))
            ->test(MaintenanceActions::class)
            ->call('resetLeaguesAndPoints')
            ->assertNotified('Réinitialisation refusée.');
    }
}
