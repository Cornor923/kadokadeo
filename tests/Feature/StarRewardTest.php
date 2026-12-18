<?php

namespace Tests\Feature;

use App\Models\Period;
use App\Models\StarRewardResult;
use App\Models\User;
use App\Models\UserStar;
use App\Services\StarRewardService;
use App\Settings\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// the Kado points of the stars of a period, paid at its close (App\Services\StarRewardService)
class StarRewardTest extends TestCase
{
    use RefreshDatabase;

    private Period $period;

    protected function setUp(): void
    {
        parent::setUp();
        $this->period = Period::factory()->create(['start_at' => now()->subDays(20), 'end_at' => now()->subDays(7)]);
        $this->setSettings(SiteSettings::class, ['star_reward_green' => 1, 'star_reward_orange' => 2, 'star_reward_red' => 4, 'star_reward_purple' => 8]);
    }

    // the counters are cumulated: a red star on a game counts a green, an orange and a red one
    private function stars(User $user, int $green, int $orange = 0, int $red = 0, int $purple = 0, ?Period $period = null): void
    {
        UserStar::query()->create([
            'user_id' => $user->id,
            'period_id' => ($period ?? $this->period)->id,
            'green_stars' => $green,
            'orange_stars' => $orange,
            'red_stars' => $red,
            'purple_stars' => $purple,
        ]);
    }

    public function test_a_red_star_brings_the_points_of_the_green_the_orange_and_the_red_ones(): void
    {
        $player = User::factory()->create(['kado_points' => 100]);
        $this->stars($player, 1, 1, 1);

        app(StarRewardService::class)->closePeriod($this->period);

        $this->assertSame(100 + 1 + 2 + 4, (int) $player->fresh()->kado_points);
        $result = StarRewardResult::query()->firstOrFail();
        $this->assertSame([1, 1, 1, 0, 7], [$result->green_stars, $result->orange_stars, $result->red_stars, $result->purple_stars, $result->kado_points]);
        $this->assertNotNull($result->user_point_id);
        $this->assertDatabaseHas('user_points', ['id' => $result->user_point_id, 'user_id' => $player->id, 'delta' => 7, 'reason' => 'star reward', 'period_id' => $this->period->id]);
    }

    public function test_every_star_of_the_period_is_paid_by_its_colour(): void
    {
        $player = User::factory()->create(['kado_points' => 0]);
        // 5 games: 1 purple, 1 red, 1 orange, 2 green
        $this->stars($player, 5, 3, 2, 1);
        // (the stars of another period are not counted)
        $this->stars($player, 9, 9, 9, 0, Period::factory()->create(['start_at' => now()->subDays(40), 'end_at' => now()->subDays(27)]));

        app(StarRewardService::class)->closePeriod($this->period);

        $this->assertSame(5 * 1 + 3 * 2 + 2 * 4 + 1 * 8, (int) $player->fresh()->kado_points);
    }

    public function test_a_player_is_paid_once_when_the_close_is_done_again(): void
    {
        $player = User::factory()->create(['kado_points' => 0]);
        $this->stars($player, 2, 1);

        app(StarRewardService::class)->closePeriod($this->period);
        app(StarRewardService::class)->closePeriod($this->period);

        $this->assertSame(4, (int) $player->fresh()->kado_points);
        $this->assertSame(1, StarRewardResult::query()->count());
        $this->assertSame(1, $player->userPoints()->count());
    }

    public function test_a_player_without_stars_gets_nothing(): void
    {
        $player = User::factory()->create(['kado_points' => 0]);
        $this->stars($player, 0);

        app(StarRewardService::class)->closePeriod($this->period);

        $this->assertSame(0, StarRewardResult::query()->count());
        $this->assertSame(0, $player->userPoints()->count());
    }

    public function test_the_points_of_each_colour_are_set_in_the_admin(): void
    {
        $this->setSettings(SiteSettings::class, ['star_reward_green' => 10, 'star_reward_orange' => 0, 'star_reward_red' => 100, 'star_reward_purple' => 0]);
        $player = User::factory()->create(['kado_points' => 0]);
        $this->stars($player, 3, 2, 1);

        app(StarRewardService::class)->closePeriod($this->period);

        $this->assertSame(3 * 10 + 1 * 100, (int) $player->fresh()->kado_points);
    }

    public function test_at_zero_points_by_colour_nothing_is_paid(): void
    {
        $this->setSettings(SiteSettings::class, ['star_reward_green' => 0, 'star_reward_orange' => 0, 'star_reward_red' => 0, 'star_reward_purple' => 0]);
        $player = User::factory()->create(['kado_points' => 0]);
        $this->stars($player, 3, 2, 1);

        app(StarRewardService::class)->closePeriod($this->period);

        $this->assertSame(0, (int) $player->fresh()->kado_points);
        $this->assertSame(0, $player->userPoints()->count());
    }

    // the paliers of a game page show what each star brings (window.Kado.star_rewards: green, orange, red)
    public function test_the_pages_know_the_kado_points_of_each_star(): void
    {
        $this->setSettings(SiteSettings::class, ['star_reward_green' => 3, 'star_reward_orange' => 5, 'star_reward_red' => 9]);

        $this->get('/')->assertOk()->assertSee('star_rewards: [3,5,9]', false);
    }
}
