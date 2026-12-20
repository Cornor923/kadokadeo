<?php

namespace Tests\Feature;

use App\Enums\LocalePreference;
use App\Filament\Resources\Games\Pages\EditGame;
use App\Filament\Resources\Games\RelationManagers\AchievementsRelationManager;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\RelationManagers\AchievementProgressRelationManager;
use App\Models\Achievement;
use App\Models\AchievementLevel;
use App\Models\Game;
use App\Models\Run;
use App\Models\User;
use App\Services\RunOutcome;
use App\Settings\SiteSettings;
use App\Settings\SkinSettings;
use Database\Seeders\AchievementsSeeder;
use Database\Seeders\GameSeeder;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\TestCase;

// the texts of the achievements (resources/lang/<language>/achievements), in the language of the player wherever he reads them
class AchievementLanguageTest extends TestCase
{
    use RefreshDatabase;

    private Game $game;

    private User $player;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setSettings(SiteSettings::class, ['achievements_enabled' => true, 'i18n_enabled' => true]);
        $this->game = Game::factory()->create(['name' => 'Bactery', 'is_active' => true]);
        $this->seed(AchievementsSeeder::class);
        $this->player = User::factory()->create(['locale' => LocalePreference::AUTO]);
    }

    private function level(string $key, int $level): AchievementLevel
    {
        return $this->game->achievements()->where('key', $key)->sole()->levels()->where('level', $level)->sole();
    }

    /** @return array{string, string} */
    private function shownIn(string $language, AchievementLevel $level): array
    {
        $shown = collect($this->withHeader('Accept-Language', $language)->getJson('/api/achievements')->assertOk()->json('data.*.levels.*'))->firstWhere('id', $level->id);

        return [$shown['title'], $shown['description']];
    }

    public function test_the_achievements_are_listed_in_the_language_of_the_player(): void
    {
        Sanctum::actingAs($this->player);
        $galaxies = $this->level('total_stars', 3);

        $this->assertSame(['Adorateur de galaxies', 'Amasser un total de 1.000 étoiles.'], $this->shownIn('fr', $galaxies));
        $this->assertSame(['Galaxy worshipper', 'Gather a total of 1,000 stars.'], $this->shownIn('en', $galaxies));

        $site = Achievement::query()->whereNull('game_id')->where('key', 'green_stars')->sole()->levels()->where('level', 1)->sole();
        $this->assertSame(['Feu vert', 'Obtenir l\'étoile verte sur 20 jeux différents.'], $this->shownIn('fr', $site));
        $this->assertSame(['Green light', 'Get the green star in 20 different games.'], $this->shownIn('en', $site));
    }

    // the target changed in the admin
    public function test_the_description_follows_the_target(): void
    {
        Sanctum::actingAs($this->player);
        $this->level('total_stars', 3)->update(['target' => 2500]);

        $this->assertSame('Amasser un total de 2.500 étoiles.', $this->shownIn('fr', $this->level('total_stars', 3))[1]);
    }

    public function test_a_level_unlocked_by_a_run_is_announced_in_the_language_of_the_player(): void
    {
        $finish = function () {
            $run = Run::factory()->for($this->game)->for($this->player)->create(['score' => null, 'completed_at' => null]);

            return app(RunOutcome::class)->finish($run, ['run_id' => $run->id, 'score' => 100, 'timestamp' => now()->timestamp, 'data' => ['k' => 25, 'm' => 0, 'w' => 70, 'b' => 5]]);
        };
        Route::middleware('api')->get('/api/test-finish', fn () => response()->json($finish()));

        $updates = collect($this->withHeader('Accept-Language', 'en')->getJson('/api/test-finish')->assertOk()->json('achievement_updates'));

        $stones = $updates->firstWhere('achievement_key', 'stones')['newly_unlocked_levels'][0];
        $this->assertSame(['Foundation builder', 'Get 70 stones in one run.'], [$stones['title'], $stones['description']]);
    }

    public function test_the_page_of_the_skins_names_the_level_in_the_language_of_the_player(): void
    {
        $this->setSettings(SkinSettings::class, ['enabled' => true]);
        $this->level('total_stars', 3)->update(['skin' => 'encre']);
        Sanctum::actingAs($this->player);

        $skins = $this->withHeader('Accept-Language', 'en')->getJson('/api/skins')->assertOk()->json('data');

        $this->assertSame(
            [['game' => 'Bactery', 'level' => 3, 'title' => 'Galaxy worshipper', 'description' => 'Gather a total of 1,000 stars.']],
            collect($skins)->firstWhere('key', 'encre')['levels'],
        );
    }

    public function test_the_admin_reads_the_texts_in_french_and_a_level_without_text_breaks_nothing(): void
    {
        $achievement = $this->game->achievements()->where('key', 'total_stars')->sole();
        $achievement->levels()->create(['level' => 4, 'target' => 5000, 'reward' => 0]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->create(['is_admin' => true, 'locale' => LocalePreference::EN]));
        app()->setLocale('en');

        Livewire::test(AchievementsRelationManager::class, ['ownerRecord' => $this->game, 'pageClass' => EditGame::class])
            ->assertTableColumnStateSet('name', 'Étoiles amassées', $achievement)
            ->mountAction(TestAction::make('edit')->table($achievement))
            ->assertMountedActionModalSee(['Adorateur de galaxies', 'Amasser un total de 1.000 étoiles.', 'total_stars 4'])
            ->callMountedAction()
            ->assertHasNoActionErrors();

        Sanctum::actingAs($this->player);
        $this->assertSame(['total_stars 4', ''], $this->shownIn('fr', $this->level('total_stars', 4)));
    }

    public function test_the_admin_names_the_achievements_of_a_player(): void
    {
        $achievement = $this->game->achievements()->where('key', 'total_stars')->sole();
        $progress = $this->player->achievementProgress()->create(['achievement_id' => $achievement->id, 'game_id' => $this->game->id, 'scope_key' => 'lifetime', 'current_value' => 12, 'completed_level' => 1, 'state' => []]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->create(['is_admin' => true]));

        Livewire::test(AchievementProgressRelationManager::class, ['ownerRecord' => $this->player, 'pageClass' => EditUser::class])
            ->assertSee('Étoiles amassées')
            ->mountAction(TestAction::make('edit')->table($progress))
            ->assertFormFieldExists('achievement_id', fn (Select $field): bool => $field->getOptions()[$achievement->id] === 'Bactery / Étoiles amassées (total_stars)');
    }

    public function test_every_achievement_and_level_has_its_french_texts_and_no_text_is_about_an_unknown_one(): void
    {
        $this->game->delete();
        $this->seed([GameSeeder::class, AchievementsSeeder::class]);
        $seeded = [];
        foreach (Achievement::query()->with('levels', 'game')->get() as $achievement) {
            $file = $achievement->game->game_key ?? 'site';
            $seeded[] = "{$file}.{$achievement->key}.name";
            foreach ($achievement->levels as $level) {
                array_push($seeded, "{$file}.{$achievement->key}.levels.{$level->level}.title", "{$file}.{$achievement->key}.levels.{$level->level}.description");
            }
        }

        $written = [];
        foreach (glob(lang_path('*/achievements/*.json')) as $path) {
            $texts = collect(json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR))->dot()->filter(fn (string $text) => trim($text) !== '');
            $language = basename(dirname($path, 2));
            $written[$language] = [...$written[$language] ?? [], ...$texts->keys()->map(fn (string $key) => basename($path, '.json').'.'.$key)];
        }

        $seeded = array_unique($seeded);
        $this->assertSame([], array_values(array_diff($seeded, $written['fr'])), 'without a French text');
        foreach ($written as $language => $texts) {
            $this->assertSame([], array_values(array_diff($texts, $seeded)), "about an unknown achievement or level ({$language})");
        }
    }
}
