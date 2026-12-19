<?php

namespace Tests\Feature;

use App\Events\ClanToast;
use App\Models\DailyGame;
use App\Models\Game;
use App\Models\Period;
use App\Models\Run;
use App\Models\User;
use App\Services\SkinService;
use App\Settings\SkinSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

// the skin of the names given by the API with each player (resources/js/components/UserName.vue)
class SkinDisplayTest extends TestCase
{
    use RefreshDatabase;

    private Game $game;

    private Period $period;

    private User $player;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setSettings(SkinSettings::class, ['enabled' => true]);
        $this->game = Game::factory()->create(['is_active' => true, 'score_rankv1' => 10000]);
        $this->period = Period::factory()->create(['start_at' => now()->subDay(), 'end_at' => now()->addDay()]);
        $this->player = $this->dressed('splash');
    }

    private function dressed(string $skin): User
    {
        $player = User::factory()->create();
        app(SkinService::class)->grant($player, $skin, User::factory()->create(['is_admin' => true]));
        app(SkinService::class)->equip($player, $skin);

        return $player;
    }

    private function playRun(User $player, array $attributes = []): Run
    {
        return Run::factory()->for($this->period)->for($this->game)->for($player)->create(['score' => 1000, 'play_time_seconds' => 10] + $attributes);
    }

    private function turnOff(): void
    {
        $this->setSettings(SkinSettings::class, ['enabled' => false]);
    }

    public function test_a_visitor_sees_the_skins_of_a_leaderboard(): void
    {
        // (no bundle of the game in the tests)
        Gate::before(fn (?User $viewer, string $ability) => $ability === 'view' ? true : null);
        $this->playRun($this->player);
        $url = "/api/games/{$this->game->id}/ranking";

        $this->getJson($url)->assertOk()->assertJsonPath('data.0.user.skin', 'splash');

        $this->turnOff();
        $this->getJson($url)->assertOk()->assertJsonPath('data.0.user.skin', null);
    }

    public function test_the_profile_gives_the_skin_of_the_player(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson("/api/users/{$this->player->etwin_id}")->assertOk()->assertJsonPath('data.skin', 'splash');
        $this->getJson('/api/user')->assertOk()->assertJsonPath('data.skin', null);

        $this->turnOff();
        $this->getJson("/api/users/{$this->player->etwin_id}")->assertOk()->assertJsonPath('data.skin', null);
    }

    // the ranking is kept in cache, not the skins
    public function test_a_skin_changed_is_seen_at_once_in_the_competition(): void
    {
        $this->playRun($this->player);
        Sanctum::actingAs($this->player);
        $this->getJson('/api/competition')->assertOk()
            ->assertJsonPath('data.0.user.skin', 'splash')
            ->assertJsonPath('me.user.skin', 'splash');

        app(SkinService::class)->unequip($this->player);
        $this->getJson('/api/competition')->assertOk()
            ->assertJsonPath('data.0.user.skin', null)
            ->assertJsonPath('me.user.skin', null);

        app(SkinService::class)->equip($this->player, 'splash');
        $this->getJson('/api/competition')->assertOk()->assertJsonPath('data.0.user.skin', 'splash');

        $this->turnOff();
        $this->getJson('/api/competition')->assertOk()
            ->assertJsonPath('data.0.user.skin', null)
            ->assertJsonPath('me.user.skin', null);
    }

    public function test_the_skins_of_the_competition_do_not_cost_a_query_by_player(): void
    {
        $queries = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson('/api/competition')->assertOk();

            return count(DB::getQueryLog());
        };
        $this->playRun($this->player);
        Sanctum::actingAs($this->player);
        $queries();
        $withOnePlayer = $queries();

        foreach (['mandapomme', 'lave', 'medusa'] as $skin) {
            $this->playRun($this->dressed($skin));
        }
        cache()->flush();
        $queries();
        $this->assertSame($withOnePlayer, $queries());
    }

    public function test_a_skin_changed_is_seen_at_once_in_the_daily_ranking(): void
    {
        $daily = DailyGame::query()->create(['day' => now()->toDateString(), 'game_id' => $this->game->id, 'seed' => 'seed', 'contract_score' => 100, 'contract_points' => 10]);
        $this->playRun($this->player, ['period_id' => null, 'daily_game_id' => $daily->id]);
        Sanctum::actingAs($this->player);
        $this->getJson('/api/daily/standings')->assertOk()->assertJsonPath('data.0.user.skin', 'splash');

        app(SkinService::class)->unequip($this->player);
        $this->getJson('/api/daily/standings')->assertOk()->assertJsonPath('data.0.user.skin', null);

        app(SkinService::class)->equip($this->player, 'splash');
        $this->turnOff();
        $this->getJson('/api/daily/standings')->assertOk()->assertJsonPath('data.0.user.skin', null);
    }

    public function test_the_feathers_give_the_skins(): void
    {
        $this->period->poidsPlumeResults()->create(['user_id' => $this->player->id, 'game_ids' => [$this->game->id], 'feathers_count' => 1, 'jackpot_total' => 0, 'shared_pool_total' => 0, 'reward' => 0]);
        Sanctum::actingAs($this->player);

        $this->getJson('/api/competition/poids-plumes')->assertOk()->assertJsonPath('0.user.skin', 'splash');
    }

    // (their players are loaded with chosen columns)
    public function test_the_comments_and_the_notifications_give_the_skin_of_their_author(): void
    {
        $owner = User::factory()->create();
        $run = $this->playRun($owner, ['replay' => 'replay-data', 'replay_frames' => 3200]);
        Sanctum::actingAs($this->player);
        $this->postJson("/api/runs/{$run->id}/comments", ['frame' => 64, 'content' => 'Joli coup'])->assertCreated()->assertJsonPath('data.author.skin', 'splash');

        Sanctum::actingAs($owner);
        $this->getJson("/api/runs/{$run->id}/comments")->assertOk()->assertJsonPath('data.0.author.skin', 'splash');
        $this->getJson('/api/notifications')->assertOk()->assertJsonPath('data.0.actor.skin', 'splash');
    }

    public function test_the_toast_of_a_clan_gives_the_skin_of_the_player(): void
    {
        $toast = fn () => ClanToast::stepCompleted(1, $this->player, $this->game, 100)->broadcastWith()['player'];
        $expected = ['etwin_id' => $this->player->etwin_id, 'display_name' => $this->player->display_name];

        $this->assertSame($expected + ['skin' => 'splash'], $toast());

        $this->turnOff();
        $this->assertSame($expected + ['skin' => null], $toast());
    }
}
