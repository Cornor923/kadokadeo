<?php

namespace Tests\Feature;

use App\Enums\AchievementCategory;
use App\Enums\AchievementProgressScope;
use App\Models\Achievement;
use App\Models\AchievementLevel;
use App\Models\Game;
use App\Models\GamePeriodStar;
use App\Models\Period;
use App\Models\User;
use App\Models\UserAchievementProgress;
use App\Settings\SiteSettings;
use Database\Seeders\AchievementsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

// the « stars » and « paradise_league » of each game, replaced by the achievements of the site: hidden by the migration, deleted
// by kado:achievements:remove-common once the players are filled
class RemoveCommonAchievementsTest extends TestCase
{
    use RefreshDatabase;

    private Game $game;

    private User $player;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setSettings(SiteSettings::class, ['achievements_enabled' => true]);
        $this->game = Game::factory()->create(['name' => 'Xian-Xiang', 'is_active' => true]);
        $this->player = User::factory()->create();
        foreach (['stars' => 3, 'paradise_league' => 1] as $key => $levels) {
            $achievement = $this->game->achievements()->create(['key' => $key, 'category' => AchievementCategory::GAME, 'progress_scope' => AchievementProgressScope::LIFETIME]);
            foreach (range(1, $levels) as $level) {
                $achievement->levels()->create(['level' => $level, 'target' => $level, 'reward' => 0]);
            }
            UserAchievementProgress::query()->create(['user_id' => $this->player->id, 'achievement_id' => $achievement->id, 'game_id' => $this->game->id, 'scope_key' => 'lifetime', 'current_value' => 1, 'completed_level' => 1]);
        }
        GamePeriodStar::query()->create(['user_id' => $this->player->id, 'game_id' => $this->game->id, 'period_id' => Period::factory()->create()->id, 'star' => 0]);
    }

    private function commonAchievements(): int
    {
        return $this->game->achievements()->whereIn('key', ['stars', 'paradise_league'])->count();
    }

    private function commonLevel(): AchievementLevel
    {
        return $this->game->achievements()->where('key', 'stars')->sole()->levels()->where('level', 2)->sole();
    }

    private function seedAndFill(): void
    {
        $this->seed(AchievementsSeeder::class);
        $this->artisan('kado:achievements:fill-site')->assertSuccessful();
    }

    public function test_they_are_deleted_once_the_players_are_filled(): void
    {
        $this->artisan('kado:achievements:remove-common')->assertFailed();
        $this->seed(AchievementsSeeder::class);
        $this->artisan('kado:achievements:remove-common')
            ->expectsOutput("Rien n'est supprimé : les succès du site de 1 joueur(s) ne sont pas remplis (kado:achievements:fill-site).")
            ->assertFailed();
        $this->assertSame(2, $this->commonAchievements());

        $this->seedAndFill();
        $this->artisan('kado:achievements:remove-common', ['--dry-run' => true])
            ->expectsOutput('À supprimer : 2 succès communs et 2 progression(s) de joueurs.')
            ->assertSuccessful();
        $this->assertSame(2, $this->commonAchievements());
        $this->artisan('kado:achievements:remove-common')->assertSuccessful();

        $this->assertSame(0, $this->commonAchievements());
        $this->assertSame([], array_values(array_diff(
            UserAchievementProgress::query()->pluck('achievement_id')->all(),
            Achievement::query()->whereNull('game_id')->pluck('id')->all(),
        )));
        // the ones of the game stay, and the seeder does not create the others again
        $this->seed(AchievementsSeeder::class);
        $this->assertSame(0, $this->commonAchievements());
        $this->assertSame(6, $this->game->achievements()->count());
        $this->artisan('kado:achievements:remove-common')->assertSuccessful();
    }

    public function test_a_level_with_a_reward_or_a_skin_stops_it(): void
    {
        $this->seedAndFill();

        $this->commonLevel()->update(['reward' => 50]);
        $this->artisan('kado:achievements:remove-common')->expectsOutput('- Xian-Xiang, stars, palier 2 : 50 points Kado, aucun skin')->assertFailed();

        $this->commonLevel()->update(['reward' => 0, 'skin' => 'encre']);
        $this->artisan('kado:achievements:remove-common')->expectsOutput('- Xian-Xiang, stars, palier 2 : 0 points Kado, encre')->assertFailed();

        $this->assertSame(2, $this->commonAchievements());
    }

    // until then: no rule, no text
    public function test_the_migration_hides_them(): void
    {
        $this->seed(AchievementsSeeder::class);

        (require database_path('migrations/2026_12_20_000001_prepare_site_achievements.php'))->up();

        Sanctum::actingAs($this->player);
        $titles = collect($this->getJson('/api/achievements')->assertOk()->json('data.*.levels.*.title'));
        $this->assertContains('Feu vert', $titles);
        $this->assertSame([], $titles->filter(fn (string $title) => preg_match('/^(stars|paradise_league) /', $title) === 1)->all());
        $this->assertSame(2, $this->commonAchievements());
    }
}
