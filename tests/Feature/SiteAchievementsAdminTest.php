<?php

namespace Tests\Feature;

use App\Enums\AchievementCategory;
use App\Enums\AchievementProgressScope;
use App\Filament\Resources\SiteAchievements\Pages\ManageSiteAchievements;
use App\Filament\Resources\SiteAchievements\SiteAchievementResource;
use App\Models\Achievement;
use App\Models\AchievementLevel;
use App\Models\Game;
use App\Models\User;
use App\Models\UserAchievementProgress;
use App\Services\SkinService;
use App\Settings\SkinSettings;
use Database\Seeders\AchievementsSeeder;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

// the page « Succès du site »: the same table and form as the tab « Succès » of a game (AchievementSkinAdminTest)
class SiteAchievementsAdminTest extends TestCase
{
    use RefreshDatabase;

    private Achievement $achievement;

    protected function setUp(): void
    {
        parent::setUp();
        Game::factory()->create(['name' => 'Bactery']);
        $this->seed(AchievementsSeeder::class);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $this->achievement = Achievement::query()->whereNull('game_id')->where('key', 'green_stars')->sole();
    }

    private function level(int $level): AchievementLevel
    {
        return $this->achievement->levels()->where('level', $level)->sole();
    }

    public function test_the_page_lists_the_achievements_without_a_game(): void
    {
        $this->get(SiteAchievementResource::getUrl())->assertOk()->assertSee('Succès du site');

        Livewire::test(ManageSiteAchievements::class)
            ->assertCanSeeTableRecords(Achievement::query()->whereNull('game_id')->get())
            ->assertCountTableRecords(4)
            ->assertTableColumnStateSet('name', 'Étoiles vertes', $this->achievement);
    }

    public function test_the_targets_the_rewards_the_skins_and_the_activity_are_changed(): void
    {
        $this->setSettings(SkinSettings::class, ['enabled' => true]);
        $player = User::factory()->create();
        UserAchievementProgress::query()->create(['user_id' => $player->id, 'achievement_id' => $this->achievement->id, 'scope_key' => 'lifetime', 'current_value' => 25, 'completed_level' => 1]);
        $item = "mountedActions.0.data.levels.record-{$this->level(1)->id}";

        $form = Livewire::test(ManageSiteAchievements::class)
            ->mountAction(TestAction::make('edit')->table($this->achievement))
            ->assertMountedActionModalSee(['Feu vert', 'Obtenir l\'étoile verte sur 20 jeux différents.'])
            ->set('mountedActions.0.data.is_active', false)
            ->set("{$item}.target", 25)
            ->set("{$item}.reward", 150)
            ->set("{$item}.skin", 'encre')
            ->assertMountedActionModalSee('1 joueur recevra ce skin')
            ->callMountedAction()
            ->assertHasActionErrors();
        $form->set("{$item}.give_skin", true)->callMountedAction()->assertHasNoActionErrors();

        $this->assertSame([25, 150, 'encre'], array_values($this->level(1)->only('target', 'reward', 'skin')));
        $this->assertFalse($this->achievement->fresh()->is_active);
        $this->assertTrue(app(SkinService::class)->owns($player, 'encre'));
    }

    public function test_an_achievement_created_there_has_no_game(): void
    {
        Livewire::test(ManageSiteAchievements::class)
            ->callAction(TestAction::make('create')->table(), ['key' => 'games_played', 'category' => AchievementCategory::GLOBAL, 'progress_scope' => AchievementProgressScope::LIFETIME, 'is_active' => true, 'levels' => []])
            ->assertHasNoActionErrors();

        $this->assertNull(Achievement::query()->where('key', 'games_played')->sole()->game_id);
    }
}
