<?php

namespace Tests\Feature;

use App\Models\Achievement;
use App\Models\AchievementLevel;
use App\Models\Game;
use App\Models\User;
use App\Services\SkinService;
use App\Settings\SiteSettings;
use App\Settings\SkinSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

// the section « Skins de pseudo » of « Mon compte » (App\Http\Controllers\Api\SkinController), the rules are in SkinServiceTest
class SkinControllerTest extends TestCase
{
    use RefreshDatabase;

    private User $player;

    private User $admin;

    private Game $game;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setSettings(SkinSettings::class, ['enabled' => true, 'prices' => ['splash' => 2000], 'for_sale' => ['splash' => true]]);
        $this->setSettings(SiteSettings::class, ['achievements_enabled' => true]);
        $this->player = User::factory()->create(['kado_points' => 3000]);
        $this->admin = User::factory()->create(['is_admin' => true]);
        $this->game = Game::factory()->create(['name' => 'Interwheel', 'is_active' => true]);
        Sanctum::actingAs($this->player);
    }

    private function level(string $skin, int $level = 1, array $achievement = []): AchievementLevel
    {
        return Achievement::query()
            ->firstOrCreate(['key' => 'elevation', 'game_id' => $this->game->id, ...$achievement], ['category' => 'game', 'progress_scope' => 'lifetime'])
            ->levels()->create(['level' => $level, 'target' => $level * 1000, 'reward' => 0, 'skin' => $skin, 'title' => "Palier {$level}", 'description' => "Monter à {$level} km"]);
    }

    /** @return array<string, array<string, mixed>> */
    private function shown(): array
    {
        return collect($this->getJson('/api/skins')->assertOk()->json('data'))->keyBy('key')->all();
    }

    public function test_a_skin_for_sale_is_shown_with_its_price(): void
    {
        $this->assertSame([
            'splash' => ['key' => 'splash', 'price' => 2000, 'owned' => false, 'active' => false, 'levels' => []],
        ], $this->shown());
    }

    public function test_a_skin_of_a_level_is_shown_with_what_to_do(): void
    {
        $this->level('encre', 3);

        $this->assertSame([
            'key' => 'encre', 'price' => null, 'owned' => false, 'active' => false,
            'levels' => [['game' => 'Interwheel', 'level' => 3, 'title' => 'Palier 3', 'description' => 'Monter à 3 km']],
        ], $this->shown()['encre']);
    }

    public function test_a_skin_shows_all_its_ways_to_get_it(): void
    {
        $this->level('splash', 1);
        $this->level('splash', 2);
        $this->level('splash', 1, ['key' => 'all_games', 'game_id' => null]);

        $skin = $this->shown()['splash'];
        $this->assertSame(2000, $skin['price']);
        $this->assertSame([['Interwheel', 'Palier 1'], ['Interwheel', 'Palier 2'], [null, 'Palier 1']], array_map(fn (array $level) => [$level['game'], $level['title']], $skin['levels']));
    }

    public function test_a_skin_that_only_the_admins_give_is_not_revealed(): void
    {
        $this->getJson('/api/skins')->assertOk()->assertDontSee('premium')->assertDontSee('Premium');

        // the same answers as for a skin that does not exist
        foreach (['premium', 'unknown'] as $skin) {
            $this->postJson("/api/skins/{$skin}/buy", ['price' => 0])->assertStatus(422)->assertJsonPath('message', 'Ce skin n\'est pas en vente.');
            $this->putJson('/api/user/skin', ['skin' => $skin])->assertStatus(422)->assertJsonPath('message', 'Vous ne possédez pas ce skin.');
        }

        app(SkinService::class)->grant($this->player, 'premium', $this->admin);
        $this->assertSame(['key' => 'premium', 'price' => null, 'owned' => true, 'active' => false, 'levels' => []], $this->shown()['premium']);
    }

    public function test_a_level_that_can_not_be_reached_does_not_reveal_its_skin(): void
    {
        $this->level('encre')->achievement->update(['is_active' => false]);
        $this->level('chouquette', 1, ['key' => 'closed', 'game_id' => Game::factory()->create(['is_active' => false])->id]);
        $this->assertSame(['splash'], array_keys($this->shown()));

        $this->level('splash', 1, ['key' => 'other']);
        $this->assertCount(1, $this->shown()['splash']['levels']);
        $this->setSettings(SiteSettings::class, ['achievements_enabled' => false]);
        $this->assertSame([], $this->shown()['splash']['levels']);
    }

    // a level does not give again a skin that an admin removed
    public function test_a_level_whose_skin_was_removed_is_no_longer_a_way_to_get_it(): void
    {
        $level = $this->level('encre');
        app(SkinService::class)->grant($this->player, 'encre', $level);
        $this->assertSame([true, []], [$this->shown()['encre']['owned'], $this->shown()['encre']['levels']]);

        app(SkinService::class)->revoke($this->player, 'encre');
        $this->assertArrayNotHasKey('encre', $this->shown());

        $this->level('encre', 2);
        $this->assertSame(['Palier 2'], array_column($this->shown()['encre']['levels'], 'title'));

        Sanctum::actingAs(User::factory()->create());
        $this->assertCount(2, $this->shown()['encre']['levels']);
    }

    // (linked later to a level the player has, who does not get it: an admin removed this skin once)
    public function test_a_level_already_reached_is_not_a_way_to_get_its_skin(): void
    {
        $level = $this->level('encre', 2);
        $this->level('encre', 3);
        $this->player->achievementProgress()->create([
            'achievement_id' => $level->achievement_id, 'game_id' => $this->game->id, 'scope_key' => 'lifetime', 'current_value' => 2000, 'completed_level' => 2, 'state' => [],
        ]);

        $this->assertSame([3], array_column($this->shown()['encre']['levels'], 'level'));
    }

    public function test_a_skin_bought_is_worn_then_taken_off_and_put_back(): void
    {
        $this->postJson('/api/skins/splash/buy', ['price' => 2000])->assertNoContent();
        $this->postJson('/api/skins/splash/buy', ['price' => 2000])->assertStatus(422)->assertJsonPath('message', 'Vous possédez déjà ce skin.');
        $this->getJson('/api/user')->assertOk()->assertJsonPath('data.skin', 'splash')->assertJsonPath('data.kado_points', 1000);
        $this->assertTrue($this->shown()['splash']['active']);

        $this->putJson('/api/user/skin', ['skin' => null])->assertNoContent();
        $this->assertNull($this->player->fresh()->skin);
        $this->assertSame([true, false], [$this->shown()['splash']['owned'], $this->shown()['splash']['active']]);

        // no longer for sale: still his
        $this->setSettings(SkinSettings::class, ['for_sale' => []]);
        $this->putJson('/api/user/skin', ['skin' => 'splash'])->assertNoContent();
        $this->assertSame('splash', $this->player->fresh()->skin);
        $this->assertNull($this->shown()['splash']['price']);

        $this->putJson('/api/user/skin')->assertStatus(422);
        $this->assertSame('splash', $this->player->fresh()->skin);
    }

    // (a key with dashes)
    public function test_a_skin_is_not_bought_without_enough_points(): void
    {
        $this->setSettings(SkinSettings::class, ['for_sale' => ['arc-en-ciel' => true], 'prices' => ['arc-en-ciel' => 3001]]);

        $this->postJson('/api/skins/arc-en-ciel/buy', ['price' => 3001])->assertStatus(422)->assertJsonPath('message', 'Vous n\'avez pas assez de points Kado pour acheter ce skin.');
        $this->assertSame([3000, null], [$this->player->fresh()->kado_points, $this->player->fresh()->skin]);
    }

    // changed by an admin since the page was loaded
    public function test_a_skin_is_not_bought_at_another_price_than_the_one_accepted(): void
    {
        foreach ([1500, 2500] as $price) {
            $this->postJson('/api/skins/splash/buy', ['price' => $price])->assertStatus(422)->assertJsonPath('message', 'Le prix de ce skin vient de changer : vérifiez-le avant de l\'acheter.');
        }
        $this->postJson('/api/skins/splash/buy')->assertStatus(422);
        $this->assertSame([3000, null], [$this->player->fresh()->kado_points, $this->player->fresh()->skin]);
    }

    public function test_the_skins_turned_off_are_refused(): void
    {
        $this->postJson('/api/skins/splash/buy', ['price' => 2000])->assertNoContent();
        $this->setSettings(SkinSettings::class, ['enabled' => false]);

        $this->getJson('/api/skins')->assertForbidden()->assertJsonPath('message', 'Les skins de pseudo ne sont pas disponibles pour le moment.');
        $this->postJson('/api/skins/splash/buy', ['price' => 2000])->assertForbidden();
        $this->putJson('/api/user/skin', ['skin' => 'splash'])->assertForbidden();
        $this->putJson('/api/user/skin', ['skin' => null])->assertForbidden();
        $this->assertSame('splash', $this->player->fresh()->skin);
    }

    public function test_the_levels_do_not_cost_a_query_each(): void
    {
        $queries = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson('/api/skins')->assertOk();

            return count(DB::getQueryLog());
        };
        $this->level('encre');
        $queries();
        $withOneLevel = $queries();

        foreach (['chouquette', 'premium', 'medusa'] as $i => $skin) {
            $this->level($skin, 1, ['key' => $skin, 'game_id' => Game::factory()->create(['name' => "Jeu {$i}", 'is_active' => true])->id]);
            $this->level($skin, 2, ['key' => $skin, 'game_id' => Game::query()->latest('id')->value('id')]);
        }
        $this->assertSame($withOneLevel, $queries());
    }
}
