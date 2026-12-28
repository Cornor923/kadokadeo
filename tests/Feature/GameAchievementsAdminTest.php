<?php

namespace Tests\Feature;

use App\Enums\AchievementCategory;
use App\Enums\AchievementProgressScope;
use App\Filament\Clusters\AchievementsCluster;
use App\Filament\Pages\ManageAchievementSettings;
use App\Filament\Pages\ManageEternaltwinSettings;
use App\Filament\Resources\GameAchievements\GameAchievementResource;
use App\Filament\Resources\GameAchievements\Pages\ManageGameAchievements;
use App\Filament\Resources\SiteAchievements\SiteAchievementResource;
use App\Models\Achievement;
use App\Models\Game;
use App\Models\User;
use Database\Seeders\AchievementsSeeder;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

// « Succès » of the admin: its tabs, and the one of the achievements of the games
class GameAchievementsAdminTest extends TestCase
{
    use RefreshDatabase;

    private Game $bactery;

    private Game $opalus;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bactery = Game::factory()->create(['name' => 'Bactery']);
        $this->opalus = Game::factory()->create(['name' => 'Opalus 2']);
        $this->seed(AchievementsSeeder::class);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->create(['is_admin' => true]));
    }

    public function test_the_tabs_in_their_order(): void
    {
        $this->get(AchievementsCluster::getUrl())->assertRedirect(ManageAchievementSettings::getUrl());

        foreach ([ManageAchievementSettings::class, ManageEternaltwinSettings::class, GameAchievementResource::class, SiteAchievementResource::class] as $tab) {
            $this->get($tab::getUrl())->assertOk()->assertSeeInOrder([
                ManageAchievementSettings::getUrl(),
                ManageEternaltwinSettings::getUrl(),
                GameAchievementResource::getUrl(),
                SiteAchievementResource::getUrl(),
            ]);
        }
    }

    public function test_the_achievements_of_the_games_by_game(): void
    {
        $total = Achievement::query()->whereNotNull('game_id')->count();

        Livewire::test(ManageGameAchievements::class)
            ->assertCountTableRecords($total)
            ->assertCanNotSeeTableRecords(Achievement::query()->whereNull('game_id')->get())
            ->filterTable('game', $this->opalus->id)
            ->assertCountTableRecords($this->opalus->achievements()->count())
            ->resetTableFilters()
            ->searchTable('Bactery')
            ->assertCountTableRecords($this->bactery->achievements()->count());
    }

    public function test_an_achievement_is_created_for_a_game_and_stays_in_it(): void
    {
        $data = ['key' => 'new_one', 'category' => AchievementCategory::GAME, 'progress_scope' => AchievementProgressScope::LIFETIME, 'is_active' => true, 'levels' => []];
        Livewire::test(ManageGameAchievements::class)
            ->callAction(TestAction::make('create')->table(), $data)
            ->assertHasActionErrors(['game_id' => 'required']);
        Livewire::test(ManageGameAchievements::class)
            ->callAction(TestAction::make('create')->table(), ['game_id' => $this->bactery->id, ...$data])
            ->assertHasNoActionErrors();
        $achievement = $this->bactery->achievements()->where('key', 'new_one')->sole();

        Livewire::test(ManageGameAchievements::class)
            ->callAction(TestAction::make('edit')->table($achievement), ['game_id' => $this->opalus->id, 'is_active' => false])
            ->assertHasNoActionErrors();

        $achievement->refresh();
        $this->assertSame($this->bactery->id, $achievement->game_id);
        $this->assertFalse($achievement->is_active);
    }
}
