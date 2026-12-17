<?php

namespace Tests\Feature;

use App\Models\Game;
use App\Models\League;
use App\Models\LeagueMembership;
use App\Models\LeaguePromotion;
use App\Models\Period;
use App\Models\PoidsPlumeResult;
use App\Models\Run;
use App\Models\User;
use App\Services\LeagueService;
use App\Services\PoidsPlumeService;
use App\Services\Rankings;
use App\Settings\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LeagueSystemTest extends TestCase
{
    use RefreshDatabase;

    public function test_period_close_promotes_fastest_tied_player_and_is_idempotent(): void
    {
        $leagueService = app(LeagueService::class);
        $beginner = $leagueService->getBeginnerLeague();
        $confirmed = League::query()->where('level', 2)->firstOrFail();
        $period = Period::factory()->create();
        $nextPeriod = Period::factory()->create();
        $game = Game::factory()->create(['name' => 'Kaskade']);
        $slowUser = User::factory()->create(['display_name' => 'slow']);
        $fastUser = User::factory()->create(['display_name' => 'fast']);
        $thirdUser = User::factory()->create(['display_name' => 'third']);

        foreach ([$slowUser, $fastUser, $thirdUser] as $user) {
            LeagueMembership::factory()
                ->for($user)
                ->for($period)
                ->for($game)
                ->for($beginner, 'league')
                ->create();
        }

        Run::factory()->for($period)->for($game)->for($slowUser)->for($beginner, 'league')->create(['score' => 100, 'play_time_seconds' => 30]);
        $promotionRun = Run::factory()->for($period)->for($game)->for($fastUser)->for($beginner, 'league')->create(['score' => 100, 'play_time_seconds' => 20]);
        Run::factory()->for($period)->for($game)->for($thirdUser)->for($beginner, 'league')->create(['score' => 50, 'play_time_seconds' => 10]);

        app(LeagueService::class)->closePeriod($period, $nextPeriod);

        $this->assertDatabaseHas('league_promotions', [
            'period_id' => $period->id,
            'next_period_id' => $nextPeriod->id,
            'game_id' => $game->id,
            'user_id' => $fastUser->id,
            'from_league_id' => $beginner->id,
            'to_league_id' => $confirmed->id,
            'run_id' => $promotionRun->id,
            'rank_position' => 1,
            'score' => 100,
            'play_time_seconds' => 20,
            'promotion_slots' => 1,
            'active_players_count' => 3,
            'promotion_reward' => 100,
        ]);

        $this->assertDatabaseHas('league_memberships', [
            'user_id' => $fastUser->id,
            'period_id' => $nextPeriod->id,
            'game_id' => $game->id,
            'league_id' => $confirmed->id,
        ]);
        $this->assertDatabaseHas('league_memberships', [
            'user_id' => $slowUser->id,
            'period_id' => $nextPeriod->id,
            'game_id' => $game->id,
            'league_id' => $beginner->id,
        ]);

        $this->assertSame(100, $fastUser->fresh()->kado_points);
        $this->assertDatabaseCount('league_promotions', 1);
        $this->assertDatabaseCount('user_points', 1);

        app(LeagueService::class)->closePeriod($period, $nextPeriod);

        $this->assertSame(100, $fastUser->fresh()->kado_points);
        $this->assertDatabaseCount('league_promotions', 1);
        $this->assertDatabaseCount('user_points', 1);
    }

    public function test_ratio_promotion_uses_ceiling_without_minimum_player_count(): void
    {
        $leagueService = app(LeagueService::class);
        $beginner = $leagueService->getBeginnerLeague();
        $confirmed = League::query()->where('level', 2)->firstOrFail();
        $period = Period::factory()->create();
        $nextPeriod = Period::factory()->create();
        $game = Game::factory()->create(['name' => 'Solo']);
        $user = User::factory()->create(['display_name' => 'solo']);
        $nextLeagueUser = User::factory()->create(['display_name' => 'confirmed']);

        LeagueMembership::factory()->for($user)->for($period)->for($game)->for($beginner, 'league')->create();
        LeagueMembership::factory()->for($nextLeagueUser)->for($period)->for($game)->for($confirmed, 'league')->create();

        $promotionRun = Run::factory()->for($period)->for($game)->for($user)->for($beginner, 'league')->create(['score' => 10, 'play_time_seconds' => 20]);

        app(LeagueService::class)->closePeriod($period, $nextPeriod);

        $this->assertDatabaseHas('league_promotions', [
            'period_id' => $period->id,
            'game_id' => $game->id,
            'user_id' => $user->id,
            'to_league_id' => $confirmed->id,
            'run_id' => $promotionRun->id,
            'promotion_slots' => 1,
            'active_players_count' => 1,
        ]);
    }

    public function test_period_close_does_not_promote_lone_player_when_next_league_is_empty(): void
    {
        $leagueService = app(LeagueService::class);
        $beginner = $leagueService->getBeginnerLeague();
        $period = Period::factory()->create();
        $nextPeriod = Period::factory()->create();
        $game = Game::factory()->create(['name' => 'Empty Next League']);
        $user = User::factory()->create(['display_name' => 'lone-player']);

        LeagueMembership::factory()->for($user)->for($period)->for($game)->for($beginner, 'league')->create();

        Run::factory()->for($period)->for($game)->for($user)->for($beginner, 'league')->create(['score' => 10, 'play_time_seconds' => 20]);

        app(LeagueService::class)->closePeriod($period, $nextPeriod);

        $this->assertDatabaseCount('league_promotions', 0);
        $this->assertDatabaseHas('league_memberships', [
            'user_id' => $user->id,
            'period_id' => $nextPeriod->id,
            'game_id' => $game->id,
            'league_id' => $beginner->id,
        ]);
    }

    public function test_period_close_promotes_lone_player_when_next_league_has_active_players(): void
    {
        $leagueService = app(LeagueService::class);
        $beginner = $leagueService->getBeginnerLeague();
        $confirmed = League::query()->where('level', 2)->firstOrFail();
        $period = Period::factory()->create();
        $nextPeriod = Period::factory()->create();
        $game = Game::factory()->create(['name' => 'Active Next League']);
        $loneUser = User::factory()->create(['display_name' => 'lone-promoted']);
        $confirmedUser = User::factory()->create(['display_name' => 'active-confirmed']);

        LeagueMembership::factory()->for($loneUser)->for($period)->for($game)->for($beginner, 'league')->create();
        LeagueMembership::factory()->for($confirmedUser)->for($period)->for($game)->for($confirmed, 'league')->create();

        $promotionRun = Run::factory()->for($period)->for($game)->for($loneUser)->for($beginner, 'league')->create(['score' => 10, 'play_time_seconds' => 20]);
        Run::factory()->for($period)->for($game)->for($confirmedUser)->for($confirmed, 'league')->create(['score' => 10, 'play_time_seconds' => 20]);

        app(LeagueService::class)->closePeriod($period, $nextPeriod);

        $this->assertDatabaseHas('league_promotions', [
            'period_id' => $period->id,
            'next_period_id' => $nextPeriod->id,
            'game_id' => $game->id,
            'user_id' => $loneUser->id,
            'from_league_id' => $beginner->id,
            'to_league_id' => $confirmed->id,
            'run_id' => $promotionRun->id,
            'rank_position' => 1,
            'promotion_slots' => 1,
            'active_players_count' => 1,
        ]);
        $this->assertDatabaseHas('league_memberships', [
            'user_id' => $loneUser->id,
            'period_id' => $nextPeriod->id,
            'game_id' => $game->id,
            'league_id' => $confirmed->id,
        ]);
    }

    public function test_lone_promotion_depends_on_next_league_members(): void
    {
        $leagueService = app(LeagueService::class);
        $beginner = $leagueService->getBeginnerLeague();
        $confirmed = League::query()->where('level', 2)->firstOrFail();
        $period = Period::factory()->create();
        $game = Game::factory()->create(['name' => 'Lone Promotion']);

        $rankings = app(Rankings::class);
        $this->assertFalse($rankings->leagueOpenAlone($game, $period->id, $beginner));
        $this->assertFalse($rankings->leagueOpenAlone($game, $period->id, $leagueService->getParadiseLeague()));

        LeagueMembership::factory()->for(User::factory()->create())->for($period)->for($game)->for($confirmed, 'league')->create();

        $this->assertTrue($rankings->leagueOpenAlone($game, $period->id, $beginner));
    }

    // the promotions shown during the period are those of its close (Rankings::promotions): the first players, with
    // the stars of their league
    public function test_the_promotions_shown_are_those_of_the_close(): void
    {
        $leagueService = app(LeagueService::class);
        $beginner = $leagueService->getBeginnerLeague();
        $period = Period::factory()->create();
        $nextPeriod = Period::factory()->create();
        $game = Game::factory()->create(['name' => 'Promotion Arrows']);

        // 6 players: 2 promotion slots, the second one without the star (10)
        $users = collect([100, 8, 7, 6, 5, 4])->map(function (int $score) use ($period, $game, $beginner) {
            $user = User::factory()->create();
            LeagueMembership::factory()->for($user)->for($period)->for($game)->for($beginner, 'league')->create();
            Run::factory()->for($period)->for($game)->for($user)->for($beginner, 'league')->create(['score' => $score, 'play_time_seconds' => 20]);

            return $user;
        });

        $this->assertSame([$game->id], $leagueService->getPromotionGameIds($users[0], $period->id));
        $this->assertSame([], $leagueService->getPromotionGameIds($users[1], $period->id));
        $this->assertSame([], $leagueService->getPromotionGameIds($users[2], $period->id));

        $leagueService->closePeriod($period, $nextPeriod);

        $this->assertSame([$users[0]->id], LeaguePromotion::query()->pluck('user_id')->all());
    }

    public function test_promotion_game_ids_of_a_lone_player_depend_on_next_league_members(): void
    {
        $leagueService = app(LeagueService::class);
        $beginner = $leagueService->getBeginnerLeague();
        $confirmed = League::query()->where('level', 2)->firstOrFail();
        $period = Period::factory()->create();
        $game = Game::factory()->create(['name' => 'Lone Arrow']);
        $user = User::factory()->create();

        LeagueMembership::factory()->for($user)->for($period)->for($game)->for($beginner, 'league')->create();
        Run::factory()->for($period)->for($game)->for($user)->for($beginner, 'league')->create(['score' => 100, 'play_time_seconds' => 20]);

        $this->assertSame([], $leagueService->getPromotionGameIds($user, $period->id));

        LeagueMembership::factory()->for(User::factory()->create())->for($period)->for($game)->for($confirmed, 'league')->create();
        cache()->flush();

        $this->assertSame([$game->id], $leagueService->getPromotionGameIds($user, $period->id));
    }

    public function test_period_close_does_not_promote_without_required_star(): void
    {
        $leagueService = app(LeagueService::class);
        $beginner = $leagueService->getBeginnerLeague();
        $period = Period::factory()->create();
        $nextPeriod = Period::factory()->create();
        $game = Game::factory()->create(['name' => 'No Star']);
        $user = User::factory()->create(['display_name' => 'no-star']);

        LeagueMembership::factory()->for($user)->for($period)->for($game)->for($beginner, 'league')->create();

        Run::factory()->for($period)->for($game)->for($user)->for($beginner, 'league')->create(['score' => 9, 'play_time_seconds' => 20]);

        app(LeagueService::class)->closePeriod($period, $nextPeriod);

        $this->assertDatabaseCount('league_promotions', 0);
        $this->assertDatabaseHas('league_memberships', [
            'user_id' => $user->id,
            'period_id' => $nextPeriod->id,
            'game_id' => $game->id,
            'league_id' => $beginner->id,
        ]);
    }

    public function test_poids_plume_rewards_are_shared_between_tied_feather_leaders(): void
    {
        $this->setPoidsPlumeRewards(101, 1000);

        $leagueService = app(LeagueService::class);
        $period = Period::factory()->create();
        $beginner = $leagueService->getBeginnerLeague();
        $paradise = $leagueService->getParadiseLeague();
        $gameOne = Game::factory()->create(['name' => 'Bactery']);
        $gameTwo = Game::factory()->create(['name' => 'Opalus']);
        $playerA = User::factory()->create(['display_name' => 'player-a']);
        $playerB = User::factory()->create(['display_name' => 'player-b']);
        $beginnerPlayer = User::factory()->create(['display_name' => 'beginner']);

        Run::factory()->for($period)->for($gameOne)->for($beginnerPlayer)->for($beginner, 'league')->create(['score' => 999, 'play_time_seconds' => 10]);
        Run::factory()->for($period)->for($gameOne)->for($playerA)->for($paradise, 'league')->create(['score' => 100, 'play_time_seconds' => 20]);
        Run::factory()->for($period)->for($gameOne)->for($playerB)->for($paradise, 'league')->create(['score' => 80, 'play_time_seconds' => 10]);
        Run::factory()->for($period)->for($gameTwo)->for($playerA)->for($paradise, 'league')->create(['score' => 100, 'play_time_seconds' => 20]);
        Run::factory()->for($period)->for($gameTwo)->for($playerB)->for($paradise, 'league')->create(['score' => 150, 'play_time_seconds' => 30]);

        app(PoidsPlumeService::class)->closePeriod($period);

        $resultA = PoidsPlumeResult::query()->where('period_id', $period->id)->where('user_id', $playerA->id)->firstOrFail();
        $resultB = PoidsPlumeResult::query()->where('period_id', $period->id)->where('user_id', $playerB->id)->firstOrFail();

        $this->assertEquals([$gameOne->id], $resultA->game_ids);
        $this->assertEquals([$gameTwo->id], $resultB->game_ids);
        $this->assertSame(1, $resultA->feathers_count);
        $this->assertSame(1, $resultB->feathers_count);
        $this->assertSame(50, $resultA->reward);
        $this->assertSame(50, $resultB->reward);
        $this->assertSame(50, $playerA->fresh()->kado_points);
        $this->assertSame(50, $playerB->fresh()->kado_points);
        $this->assertDatabaseMissing('poids_plume_results', ['user_id' => $beginnerPlayer->id]);

        app(PoidsPlumeService::class)->closePeriod($period);

        $this->assertDatabaseCount('poids_plume_results', 2);
        $this->assertDatabaseCount('user_points', 2);
    }

    public function test_current_period_feather_leaderboard_counts_paradise_wins_per_game(): void
    {
        $leagueService = app(LeagueService::class);
        $paradise = $leagueService->getParadiseLeague();
        $currentPeriod = Period::factory()->create([
            'start_at' => now()->subDays(2),
            'end_at' => now()->addDays(11),
        ]);
        $previousPeriod = Period::factory()->create([
            'start_at' => now()->subDays(30),
            'end_at' => now()->subDays(17),
        ]);
        $gameOne = Game::factory()->create(['name' => 'Feather Game One']);
        $gameTwo = Game::factory()->create(['name' => 'Feather Game Two']);
        $gameThree = Game::factory()->create(['name' => 'Feather Game Three']);
        $playerA = User::factory()->create(['display_name' => 'feather-player-a']);
        $playerB = User::factory()->create(['display_name' => 'feather-player-b']);
        $playerWithoutFeathers = User::factory()->create(['display_name' => 'no-feathers']);

        Run::factory()->for($currentPeriod)->for($gameOne)->for($playerWithoutFeathers)
            ->for($leagueService->getBeginnerLeague(), 'league')->create(['score' => 9999]);
        Run::factory()->for($currentPeriod)->for($gameOne)->for($playerA)->for($paradise, 'league')->create(['score' => 100]);
        Run::factory()->for($currentPeriod)->for($gameOne)->for($playerB)->for($paradise, 'league')->create(['score' => 90]);
        Run::factory()->for($currentPeriod)->for($gameTwo)->for($playerA)->for($paradise, 'league')->create(['score' => 100]);
        Run::factory()->for($currentPeriod)->for($gameThree)->for($playerB)->for($paradise, 'league')->create(['score' => 200]);
        Run::factory()->for($previousPeriod)->for($gameTwo)->for($playerB)->for($paradise, 'league')->create(['score' => 1000]);

        $this->actingAs($playerA, 'sanctum')
            ->getJson('/api/competition/poids-plumes')
            ->assertOk()
            ->assertJsonCount(2)
            ->assertJsonPath('0.rank', 1)
            ->assertJsonPath('0.user.display_name', 'feather-player-a')
            ->assertJsonPath('0.feathers_count', 2)
            ->assertJsonPath('1.user.display_name', 'feather-player-b')
            ->assertJsonPath('1.feathers_count', 1);
    }

    public function test_poids_plume_shared_pool_is_split_equally_between_non_winners_with_two_feathers(): void
    {
        $this->setPoidsPlumeRewards(1000, 301);

        $leagueService = app(LeagueService::class);
        $period = Period::factory()->create();
        $paradise = $leagueService->getParadiseLeague();
        $games = Game::factory()->count(8)->sequence(fn ($sequence) => ['name' => 'Shared Pool Game '.$sequence->index])->create();
        $winner = User::factory()->create(['display_name' => 'winner']);
        $secondA = User::factory()->create(['display_name' => 'second-a']);
        $secondB = User::factory()->create(['display_name' => 'second-b']);
        $single = User::factory()->create(['display_name' => 'single']);

        foreach ([$winner, $winner, $winner, $secondA, $secondA, $secondB, $secondB, $single] as $index => $player) {
            Run::factory()->for($period)->for($games[$index])->for($player)->for($paradise, 'league')->create(['score' => 100]);
        }

        app(PoidsPlumeService::class)->closePeriod($period);
        app(PoidsPlumeService::class)->closePeriod($period);

        $this->assertSame(1000, $winner->fresh()->kado_points);
        $this->assertSame(150, $secondA->fresh()->kado_points);
        $this->assertSame(150, $secondB->fresh()->kado_points);
        $this->assertSame(0, $single->fresh()->kado_points);
        $this->assertDatabaseCount('poids_plume_results', 4);
        $this->assertDatabaseCount('user_points', 3);
        $this->assertDatabaseHas('user_points', ['user_id' => $winner->id, 'delta' => 1000, 'reason' => 'poids plume jackpot']);
        $this->assertDatabaseHas('user_points', ['user_id' => $secondA->id, 'delta' => 150, 'reason' => 'poids plume shared pool']);
        $this->assertDatabaseHas('poids_plume_results', ['user_id' => $single->id, 'reward' => 0, 'shared_pool_total' => 301]);
    }

    public function test_feather_leaderboard_shows_potential_rewards_and_paid_rewards_of_previous_periods(): void
    {
        $this->setPoidsPlumeRewards(1000, 500);

        $leagueService = app(LeagueService::class);
        $paradise = $leagueService->getParadiseLeague();
        $previousPeriod = Period::factory()->create([
            'start_at' => now()->subDays(15),
            'end_at' => now()->subDays(2),
        ]);
        $currentPeriod = Period::factory()->create([
            'start_at' => now()->subDays(2),
            'end_at' => now()->addDays(11),
        ]);
        $games = Game::factory()->count(5)->sequence(fn ($sequence) => ['name' => 'Leaderboard Game '.$sequence->index])->create();
        $playerA = User::factory()->create(['display_name' => 'reward-player-a']);
        $playerB = User::factory()->create(['display_name' => 'reward-player-b']);

        foreach ([$playerA, $playerA, $playerA, $playerB, $playerB] as $index => $player) {
            Run::factory()->for($currentPeriod)->for($games[$index])->for($player)->for($paradise, 'league')->create(['score' => 100]);
        }
        Run::factory()->for($previousPeriod)->for($games[0])->for($playerB)->for($paradise, 'league')->create(['score' => 100]);
        app(PoidsPlumeService::class)->closePeriod($previousPeriod);
        // the rewards of a closed period are the ones paid, whatever the settings say now
        $this->setPoidsPlumeRewards(5, 5);

        $this->actingAs($playerA, 'sanctum')
            ->getJson('/api/competition/poids-plumes?period='.$previousPeriod->id)
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.user.display_name', 'reward-player-b')
            ->assertJsonPath('0.reward', 1000)
            ->assertJsonPath('0.is_jackpot_winner', true);

        $this->actingAs($playerA, 'sanctum')
            ->getJson('/api/competition/poids-plumes')
            ->assertOk()
            ->assertJsonCount(2)
            ->assertJsonPath('0.user.display_name', 'reward-player-a')
            ->assertJsonPath('0.reward', 5)
            ->assertJsonPath('0.is_jackpot_winner', true)
            ->assertJsonPath('1.user.display_name', 'reward-player-b')
            ->assertJsonPath('1.reward', 5)
            ->assertJsonPath('1.is_jackpot_winner', false);

        $this->actingAs($playerA, 'sanctum')
            ->getJson('/api/competition/poids-plumes?period=999999')
            ->assertUnprocessable();
    }

    private function setPoidsPlumeRewards(int $jackpot, int $sharedPool): void
    {
        $settings = app(SiteSettings::class);
        $settings->poids_plume_jackpot = $jackpot;
        $settings->poids_plume_shared_pool = $sharedPool;
        $settings->save();
    }
}
