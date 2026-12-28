<?php

namespace Tests\Feature;

use App\Enums\AchievementCategory;
use App\Enums\AchievementProgressScope;
use App\Enums\SkinOrigin;
use App\Filament\Pages\ManageAchievementSettings;
use App\Models\Achievement;
use App\Models\AchievementLevel;
use App\Models\Game;
use App\Models\User;
use App\Models\UserAchievementProgress;
use App\Models\UserNotification;
use App\Models\UserSkin;
use App\Services\SkinService;
use App\Settings\SkinSettings;
use Database\Seeders\AchievementsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AchievementsSeederTest extends TestCase
{
    use RefreshDatabase;

    private const FIRST_SKINS = [
        'Interwheel elevation 3' => 'encre',
        'Iron Chouquette lapinvincibles_wave 1' => 'chouquette',
        'Opalus 2 rainbow 1' => 'arc-en-ciel',
        'Tubulo green_paint 3' => 'tubulo',
    ];

    private function games(): void
    {
        foreach (['Interwheel', 'Iron Chouquette', 'Opalus 2', 'Piou-Piou', 'Tubulo'] as $name) {
            Game::factory()->create(['name' => $name]);
        }
    }

    private function level(string $game, string $key, int $level): AchievementLevel
    {
        return Game::query()->where('name', $game)->sole()->achievements()->where('key', $key)->sole()->levels()->where('level', $level)->sole();
    }

    /** @return array<string, string> */
    private function linkedSkins(): array
    {
        return AchievementLevel::query()->with('achievement.game')->whereNotNull('skin')->get()
            ->mapWithKeys(fn (AchievementLevel $level) => ["{$level->achievement->game->name} {$level->achievement->key} {$level->level}" => $level->skin])
            ->sortKeys()->all();
    }

    public function test_running_it_again_keeps_the_achievements_and_the_progress(): void
    {
        $game = Game::factory()->create(['name' => 'Xian-Xiang']);
        $this->seed(AchievementsSeeder::class);
        $achievementIds = Achievement::orderBy('id')->pluck('id')->all();
        $levelIds = AchievementLevel::orderBy('id')->pluck('id')->all();
        $progress = UserAchievementProgress::create([
            'user_id' => User::factory()->create()->id,
            'achievement_id' => $game->achievements()->where('key', 'total_tiles')->sole()->id,
            'game_id' => $game->id,
            'scope_key' => 'lifetime',
            'current_value' => 1234,
            'completed_level' => 1,
        ]);

        $this->seed(AchievementsSeeder::class);

        $this->assertSame($achievementIds, Achievement::orderBy('id')->pluck('id')->all());
        $this->assertSame($levelIds, AchievementLevel::orderBy('id')->pluck('id')->all());
        $this->assertSame(1234, $progress->fresh()->current_value);
        $this->assertSame(1, $progress->fresh()->completed_level);
    }

    public function test_it_updates_what_changed_and_adds_what_is_missing(): void
    {
        $game = Game::factory()->create(['name' => 'Xian-Xiang']);
        $this->seed(AchievementsSeeder::class);
        $level = $game->achievements()->where('key', 'total_tiles')->sole()->levels()->where('level', 2)->sole();
        $seeded = $level->only('target', 'reward');
        $level->update(['target' => 1999, 'reward' => 1]);
        $game->achievements()->where('key', 'min_score')->delete();

        $this->seed(AchievementsSeeder::class);

        $this->assertSame($seeded, $level->fresh()->only('target', 'reward'));
        $this->assertSame(1, $game->achievements()->where('key', 'min_score')->count());
    }

    // on a new database: the migration found no achievement
    public function test_it_gives_the_first_skins_to_the_levels_it_creates_only(): void
    {
        $this->games();
        $this->seed(AchievementsSeeder::class);
        $this->assertSame(self::FIRST_SKINS, $this->linkedSkins());

        $this->level('Interwheel', 'elevation', 3)->update(['skin' => null]);
        $this->level('Opalus 2', 'rainbow', 1)->update(['skin' => 'lave']);
        $this->seed(AchievementsSeeder::class);

        $this->assertSame(['Iron Chouquette lapinvincibles_wave 1' => 'chouquette', 'Opalus 2 rainbow 1' => 'lave', 'Tubulo green_paint 3' => 'tubulo'], $this->linkedSkins());
    }

    // on a database that has its achievements
    public function test_the_migration_links_the_first_skins_and_gives_them_to_the_players_who_have_the_level(): void
    {
        $this->setSettings(SkinSettings::class, ['enabled' => true]);
        $this->games();
        $this->seed(AchievementsSeeder::class);
        AchievementLevel::query()->update(['skin' => null]);
        $this->level('Opalus 2', 'rainbow', 1)->update(['skin' => 'lave']);
        $everest = $this->level('Interwheel', 'elevation', 3);
        [$has, $almost] = User::factory()->count(2)->create()->all();
        foreach ([[$has, $everest, 3], [$almost, $everest, 2], [$almost, $this->level('Opalus 2', 'rainbow', 1), 1]] as [$user, $level, $completed]) {
            UserAchievementProgress::create(['user_id' => $user->id, 'achievement_id' => $level->achievement_id, 'scope_key' => 'lifetime', 'current_value' => 1, 'completed_level' => $completed]);
        }
        $migration = require database_path('migrations/2026_12_19_000003_link_first_skins_to_achievement_levels.php');

        $migration->up();
        $migration->up();

        // (a level an admin linked already is left alone)
        $this->assertSame(array_merge(self::FIRST_SKINS, ['Opalus 2 rainbow 1' => 'lave']), $this->linkedSkins());
        $given = UserSkin::query()->sole();
        $this->assertSame([$has->id, 'encre', SkinOrigin::ACHIEVEMENT, $everest->id], [$given->user_id, $given->skin, $given->origin, $given->source_id]);
        $this->assertSame(0, UserNotification::query()->count());
        // the level knows it gave it
        $this->assertSame(0, app(SkinService::class)->receivers($everest, 'encre')->count());
    }

    public function test_the_migration_needs_neither_the_games_nor_the_levels(): void
    {
        Game::factory()->create(['name' => 'Interwheel'])->achievements()->create(['key' => 'elevation', 'category' => AchievementCategory::GAME, 'progress_scope' => AchievementProgressScope::LIFETIME]);

        (require database_path('migrations/2026_12_19_000003_link_first_skins_to_achievement_levels.php'))->up();

        $this->assertSame(0, AchievementLevel::query()->whereNotNull('skin')->count());
    }

    public function test_it_creates_the_achievements_of_xian_xiang_from_a_table_with_others_already_there(): void
    {
        $game = Game::factory()->create(['name' => 'Xian-Xiang']);
        $game->achievements()->create(['key' => 'total_tiles', 'category' => AchievementCategory::GAME, 'progress_scope' => AchievementProgressScope::LIFETIME]);

        $this->seed(AchievementsSeeder::class);

        $this->assertEqualsCanonicalizing(
            ['total_tiles', 'perfect_neighbours', 'perfect_pairs', 'no_one_point_pair', 'min_score', 'perfect_colors'],
            $game->achievements()->pluck('key')->all(),
        );
    }

    public function test_it_creates_the_achievements_of_the_site_once(): void
    {
        $this->seed(AchievementsSeeder::class);
        $this->seed(AchievementsSeeder::class);

        $levels = Achievement::query()->with('levels')->whereNull('game_id')->get()
            ->mapWithKeys(fn (Achievement $achievement) => [$achievement->key => $achievement->levels->pluck('reward', 'target')->all()])
            ->sortKeys()->all();
        $stars = [20 => 100, 60 => 500, 80 => 2000];
        $this->assertSame(['green_stars' => $stars, 'orange_stars' => $stars, 'paradise_league' => [10 => 500, 50 => 2000, 90 => 10000], 'red_stars' => $stars], $levels);
        $this->assertSame(4, Achievement::query()->where('category', AchievementCategory::GLOBAL)->count());
    }

    public function test_the_admin_updates_the_achievements_without_deleting_them(): void
    {
        $game = Game::factory()->create(['name' => 'Xian-Xiang']);
        $this->seed(AchievementsSeeder::class);
        $achievement = $game->achievements()->where('key', 'total_tiles')->sole();
        $reward = $achievement->levels()->where('level', 1)->sole()->reward;
        $achievement->levels()->where('level', 1)->update(['reward' => $reward + 1]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::actingAs(User::factory()->create(['is_admin' => true]))
            ->test(ManageAchievementSettings::class)
            ->callAction('sync')
            ->assertNotified('Succès mis à jour.');

        $this->assertSame($reward, $achievement->levels()->where('level', 1)->sole()->reward);
        $this->assertNotNull($achievement->fresh());
    }

    public function test_the_achievements_deleted_and_created_again_keep_the_skins_chosen_by_the_admins(): void
    {
        $this->games();
        $this->seed(AchievementsSeeder::class);
        $this->level('Interwheel', 'elevation', 3)->update(['skin' => null]);
        $jumps = $this->level('Interwheel', 'total_jumps', 1);
        $jumps->update(['skin' => 'lave']);
        // one who has the skin of a level, one from whom an admin removed it
        [$owner, $removed] = User::factory()->count(2)->create()->all();
        $skins = app(SkinService::class);
        $skins->grant($owner, 'lave', $jumps);
        $skins->grant($removed, 'lave', $jumps);
        $skins->revoke($removed, 'lave');
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::actingAs(User::factory()->create(['is_admin' => true]))
            ->test(ManageAchievementSettings::class)
            ->callAction('recreate')
            ->assertNotified('Succès supprimés et recréés.');

        $this->assertSame([
            'Interwheel total_jumps 1' => 'lave',
            'Iron Chouquette lapinvincibles_wave 1' => 'chouquette',
            'Opalus 2 rainbow 1' => 'arc-en-ciel',
            'Tubulo green_paint 3' => 'tubulo',
        ], $this->linkedSkins());

        // the new level knows both
        $new = $this->level('Interwheel', 'total_jumps', 1);
        $this->assertNotSame($jumps->id, $new->id);
        $this->assertFalse($skins->grant($removed, 'lave', $new));
        $this->assertSame([], $skins->ownedBy($removed));
        $skins->takeBack($owner, $new);
        $this->assertSame([], $skins->ownedBy($owner));
    }
}
