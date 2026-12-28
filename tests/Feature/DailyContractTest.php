<?php

namespace Tests\Feature;

use App\Models\DailyGame;
use App\Models\Game;
use App\Services\GameService;
use App\Settings\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// the contract of the daily game, drawn with the settings of the site (the curves: Tests\Unit\DailyContractTest)
class DailyContractTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_contract_follows_the_settings(): void
    {
        $game = Game::factory()->create(['stars' => [1000, 2000, 3000], 'score_rankv1' => 4000]);

        // the default ones
        for ($i = 0; $i < 200; $i++) {
            [$score, $points] = app(GameService::class)->getContract($game);
            $this->assertThat($score, $this->logicalAnd($this->greaterThanOrEqual(2000), $this->lessThanOrEqual(4000)));
            $this->assertThat($points, $this->logicalAnd($this->greaterThanOrEqual(1), $this->lessThanOrEqual(500)));
        }

        $this->setSettings(SiteSettings::class, [
            'daily_contract_lambda' => 10_000,
            'daily_contract_kado_min' => 42,
            'daily_contract_kado_max' => 43,
        ]);
        [$score, $points] = app(GameService::class)->getContract($game);
        $this->assertEqualsWithDelta(2000, $score, 10);
        $this->assertSame(42, $points);
    }

    public function test_a_new_daily_game_has_its_contract_and_the_past_ones_keep_theirs(): void
    {
        $game = Game::factory()->create(['stars' => [1000, 2000, 3000], 'score_rankv1' => null]);
        $past = DailyGame::create(['day' => today()->subDay()->toDateString(), 'game_id' => $game->id, 'seed' => 'past', 'contract_score' => 12, 'contract_points' => 10000]);

        $this->artisan('kado:prepare-daily-game')->assertSuccessful();

        $daily = DailyGame::query()->latest('day')->firstOrFail();
        $this->assertNotSame($past->id, $daily->id);
        $this->assertThat($daily->contract_score, $this->logicalAnd($this->greaterThanOrEqual(2000), $this->lessThanOrEqual(3000)));
        $this->assertThat($daily->contract_points, $this->logicalAnd($this->greaterThanOrEqual(1), $this->lessThanOrEqual(4)));
        $this->assertSame([12, 10000], [$past->refresh()->contract_score, $past->contract_points]);
    }
}
