<?php

namespace Tests\Feature;

use App\Enums\KadoPointReason;
use App\Models\Game;
use App\Models\Period;
use App\Models\Run;
use App\Models\User;
use App\Models\UserPoint;
use App\Services\RunOutcome;
use App\Settings\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// the Kado points of a star, paid when the run that wins it ends and taken back with it (App\Services\RunOutcome)
class StarRewardTest extends TestCase
{
    use RefreshDatabase;

    private Period $period;

    private User $player;

    private Game $game;

    protected function setUp(): void
    {
        parent::setUp();
        $this->period = Period::factory()->create(['start_at' => now()->subDay()->startOfDay(), 'end_at' => now()->addDays(12)->endOfDay()]);
        $this->player = User::factory()->create(['kado_points' => 0]);
        $this->game = Game::factory()->create(['stars' => [10, 20, 30, 40]]);
        $this->setSettings(SiteSettings::class, ['star_reward_green' => 1, 'star_reward_orange' => 2, 'star_reward_red' => 4, 'star_reward_purple' => 8]);
    }

    // a run of the player on the game, finished with $score (no contract)
    private function finish(int $score, ?Game $game = null, ?Period $period = null): Run
    {
        $run = Run::factory()->for($this->player)->for($game ?? $this->game)->for($period ?? $this->period)
            ->create(['score' => null, 'completed_at' => null, 'contract_score' => 0, 'contract_points' => 0]);
        app(RunOutcome::class)->finish($run, ['run_id' => $run->id, 'score' => $score, 'timestamp' => now()->timestamp]);

        return $run->fresh();
    }

    private function points(): int
    {
        return (int) $this->player->fresh()->kado_points;
    }

    public function test_a_red_star_from_nothing_brings_the_green_the_orange_and_the_red_ones_at_once(): void
    {
        $this->finish(35);

        $this->assertSame(1 + 2 + 4, $this->points());
        $this->assertSame([1, 2, 4], UserPoint::query()->where('reason', KadoPointReason::STAR_REWARD->value)->orderBy('id')->pluck('delta')->all());
        $this->assertSame([$this->period->id], UserPoint::query()->distinct()->pluck('period_id')->all());
    }

    public function test_from_a_green_star_to_an_orange_one_brings_the_orange_one(): void
    {
        $this->finish(15);
        $this->assertSame(1, $this->points());

        $this->finish(25);
        $this->assertSame(1 + 2, $this->points());
    }

    public function test_a_star_already_won_in_the_period_brings_nothing_more(): void
    {
        $this->finish(25);
        $this->finish(28);
        $this->finish(5);

        $this->assertSame(1 + 2, $this->points());
    }

    public function test_each_game_and_each_period_pays_its_stars(): void
    {
        $this->finish(15);
        $this->finish(15, Game::factory()->create(['stars' => [10, 20, 30]]));
        $this->finish(15, period: Period::factory()->create(['start_at' => now()->subDays(20), 'end_at' => now()->subDays(8)]));

        $this->assertSame(3, $this->points());
    }

    public function test_a_run_found_cheated_takes_back_its_stars_and_a_cheat_cleared_gives_them_back(): void
    {
        $run = $this->finish(35);

        app(RunOutcome::class)->markCheated($run);
        $this->assertSame(0, $this->points());
        $this->assertSame([-1, -2, -4], UserPoint::query()->where('reason', KadoPointReason::STAR_REWARD_TAKEN_BACK->value)->orderBy('id')->pluck('delta')->all());

        app(RunOutcome::class)->clearCheat($run->fresh());
        $this->assertSame(7, $this->points());
    }

    // the stars that are left are those of the best run left: only the lost ones are taken back
    public function test_a_run_deleted_takes_back_the_stars_the_best_run_left_does_not_reach(): void
    {
        $this->finish(15);
        $best = $this->finish(35);

        app(RunOutcome::class)->delete($best);
        $this->assertSame(1, $this->points());

        app(RunOutcome::class)->restore($best->fresh());
        $this->assertSame(7, $this->points());
    }

    // what a star brings is the value of its colour when it is won, and all of it is taken back
    public function test_a_star_taken_back_returns_what_it_paid_even_after_a_change_of_the_settings(): void
    {
        $run = $this->finish(15);
        $this->setSettings(SiteSettings::class, ['star_reward_green' => 5]);

        app(RunOutcome::class)->markCheated($run);

        $this->assertSame(0, $this->points());
    }

    public function test_at_zero_points_by_colour_nothing_is_paid(): void
    {
        $this->setSettings(SiteSettings::class, ['star_reward_green' => 0, 'star_reward_orange' => 0, 'star_reward_red' => 0, 'star_reward_purple' => 0]);

        $this->finish(45);

        $this->assertSame(0, $this->points());
        $this->assertSame(0, UserPoint::query()->count());
    }

    // the paliers of a game page show what each star brings (window.Kado.star_rewards: green, orange, red, purple)
    public function test_the_pages_know_the_kado_points_of_each_star(): void
    {
        $this->setSettings(SiteSettings::class, ['star_reward_green' => 3, 'star_reward_orange' => 5, 'star_reward_red' => 9]);

        $this->get('/')->assertOk()->assertSee('star_rewards: [3,5,9,8]', false);
    }
}
