<?php

namespace Tests\Feature;

use App\Enums\NotificationType;
use App\Enums\SkinOrigin;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\RelationManagers\UserPointsRelationManager;
use App\Filament\Resources\Users\RelationManagers\UserSkinsRelationManager;
use App\Models\Achievement;
use App\Models\AchievementLevel;
use App\Models\Game;
use App\Models\User;
use App\Models\UserNotification;
use App\Models\UserSkin;
use App\Services\SkinService;
use App\Settings\SkinSettings;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

// the tab « Skins de pseudo » of a player in the admin: where his skins come from, the ones given and removed by an admin
class UserSkinsAdminTest extends TestCase
{
    use RefreshDatabase;

    private SkinService $skins;

    private User $admin;

    private User $player;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setSettings(SkinSettings::class, ['enabled' => true]);
        $this->skins = app(SkinService::class);
        $this->admin = User::factory()->create(['is_admin' => true, 'display_name' => 'Boss']);
        $this->player = User::factory()->create(['kado_points' => 3000]);
        $this->actingAs($this->admin);
    }

    private function skinsOfPlayer(): Testable
    {
        return Livewire::test(UserSkinsRelationManager::class, ['ownerRecord' => $this->player->fresh(), 'pageClass' => EditUser::class]);
    }

    private function level(string $game, string $title): AchievementLevel
    {
        $achievement = Achievement::query()->create([
            'game_id' => Game::factory()->create(['name' => $game])->id, 'key' => 'height', 'category' => 'game', 'progress_scope' => 'lifetime',
        ]);

        return AchievementLevel::query()->create(['achievement_id' => $achievement->id, 'level' => 2, 'target' => 10, 'reward' => 0, 'title' => $title]);
    }

    private function row(string $skin, SkinOrigin $origin): UserSkin
    {
        return UserSkin::query()->where('user_id', $this->player->id)->where('skin', $skin)->where('origin', $origin)->sole();
    }

    // ---------------------------------------------------------------- the list

    public function test_the_page_of_the_player_has_the_tab(): void
    {
        $this->get("/admin/users/{$this->player->id}/edit")->assertOk()->assertSee('Skins de pseudo');
    }

    public function test_a_player_without_skins(): void
    {
        $this->skinsOfPlayer()->assertOk()->assertCountTableRecords(0)->assertSee('Aucun skin de pseudo');
    }

    public function test_the_admin_sees_where_the_skins_come_from(): void
    {
        $this->skins->buy($this->player, 'splash');
        $this->skins->grant($this->player, 'premium', $this->admin);
        $this->skins->grant($this->player, 'encre', $this->level('Interwheel', 'Plus haut que haut'));
        $this->skins->grant(User::factory()->create(), 'galaxie', $this->admin);

        $this->skinsOfPlayer()
            ->assertCountTableRecords(3)
            ->assertTableColumnFormattedStateSet('skin', 'Splash', $this->row('splash', SkinOrigin::PURCHASE))
            ->assertTableColumnFormattedStateSet('origin', 'Achat', $this->row('splash', SkinOrigin::PURCHASE))
            ->assertTableColumnStateSet('state', 'Porté', $this->row('splash', SkinOrigin::PURCHASE))
            ->assertTableColumnFormattedStateSet('origin', 'Don d\'un admin', $this->row('premium', SkinOrigin::ADMIN))
            ->assertTableColumnStateSet('source', 'Boss', $this->row('premium', SkinOrigin::ADMIN))
            ->assertTableColumnStateSet('state', 'Possédé', $this->row('premium', SkinOrigin::ADMIN))
            ->assertTableColumnFormattedStateSet('origin', 'Palier de succès', $this->row('encre', SkinOrigin::ACHIEVEMENT))
            ->assertTableColumnStateSet('source', 'Interwheel : Plus haut que haut (palier 2)', $this->row('encre', SkinOrigin::ACHIEVEMENT));
    }

    public function test_what_is_gone_does_not_break_the_list(): void
    {
        $gone = User::factory()->create(['is_admin' => true]);
        $level = $this->level('Interwheel', 'Plus haut que haut');
        $this->skins->grant($this->player, 'premium', $gone);
        $this->skins->grant($this->player, 'encre', $level);
        $this->skins->grant($this->player, 'medusa', $this->admin);
        $this->skins->equip($this->player, 'medusa');
        $gone->delete();
        $level->delete();
        config(['kado.skins' => array_diff_key(config('kado.skins'), ['medusa' => true])]);

        $this->skinsOfPlayer()
            ->assertOk()
            ->assertTableColumnStateSet('source', "Admin supprimé (n° {$gone->id})", $this->row('premium', SkinOrigin::ADMIN))
            ->assertTableColumnStateSet('source', "Palier supprimé (n° {$level->id})", $this->row('encre', SkinOrigin::ACHIEVEMENT))
            ->assertTableColumnFormattedStateSet('skin', 'medusa', $this->row('medusa', SkinOrigin::ADMIN))
            ->assertTableColumnStateSet('state', 'Hors catalogue', $this->row('medusa', SkinOrigin::ADMIN));
    }

    public function test_the_sources_are_not_read_row_by_row(): void
    {
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->skinsOfPlayer()->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };
        $this->skins->grant($this->player, 'premium', $this->admin);
        $this->skins->grant($this->player, 'encre', $this->level('Interwheel', 'Un'));
        $few = $count();

        foreach (['splash', 'mandapomme', 'medusa'] as $skin) {
            $this->skins->grant($this->player, $skin, User::factory()->create(['is_admin' => true]));
            $this->skins->grant($this->player, $skin, $this->level("Jeu {$skin}", $skin));
        }

        $this->assertSame($few, $count());
    }

    // ---------------------------------------------------------------- give

    public function test_the_admin_gives_a_skin(): void
    {
        $this->skinsOfPlayer()
            ->callAction(TestAction::make('giveSkin')->table(), ['skin' => 'premium'])
            ->assertHasNoErrors()
            ->assertNotified('« Premium » a été donné.');

        $this->assertSame($this->admin->id, $this->row('premium', SkinOrigin::ADMIN)->source_id);
        // not worn at once, and he is told
        $this->assertNull($this->player->fresh()->skin);
        $notification = UserNotification::query()->where('user_id', $this->player->id)->sole();
        $this->assertSame([NotificationType::SKIN_RECEIVED, 'premium'], [$notification->type, $notification->skin]);
    }

    public function test_a_skin_given_again_by_the_same_admin_is_not_a_success(): void
    {
        $this->skins->grant($this->player, 'premium', $this->admin);

        $this->skinsOfPlayer()
            ->callAction(TestAction::make('giveSkin')->table(), ['skin' => 'premium'])
            ->assertNotified('Rien n\'a été donné.');

        $this->assertSame(1, $this->player->userSkins()->count());
        $this->assertSame(1, UserNotification::query()->count());
    }

    public function test_only_the_skins_of_the_catalogue_are_given(): void
    {
        $this->skinsOfPlayer()
            ->callAction(TestAction::make('giveSkin')->table(), ['skin' => 'nope'])
            ->assertHasFormErrors(['skin']);

        $this->assertSame(0, $this->player->userSkins()->count());
    }

    public function test_a_skin_given_while_the_skins_are_off_is_kept_without_telling_the_player(): void
    {
        $this->setSettings(SkinSettings::class, ['enabled' => false]);

        $this->skinsOfPlayer()
            ->assertSee('Les skins de pseudo sont désactivés')
            ->callAction(TestAction::make('giveSkin')->table(), ['skin' => 'premium'])
            ->assertNotified('« Premium » a été donné.');

        $this->assertSame(['premium'], $this->skins->ownedBy($this->player));
        $this->assertSame(0, UserNotification::query()->count());
    }

    // ---------------------------------------------------------------- remove

    public function test_the_admin_removes_a_skin_bought_and_worn(): void
    {
        $this->skins->buy($this->player, 'splash');
        $this->skins->grant($this->player, 'splash', $this->admin);

        $this->skinsOfPlayer()
            ->mountAction(TestAction::make('revokeSkin')->table($this->row('splash', SkinOrigin::PURCHASE)))
            ->assertMountedActionModalSee(['pas remboursé', 'Ajuster les points Kado'])
            ->callMountedAction()
            ->assertNotified('« Splash » a été retiré.')
            ->assertTableColumnStateSet('state', 'Retiré', $this->row('splash', SkinOrigin::PURCHASE))
            ->assertTableColumnStateSet('state', 'Retiré', $this->row('splash', SkinOrigin::ADMIN));

        // every origin is gone, the price is not paid back and the player is not told
        $player = $this->player->fresh();
        $this->assertSame([[], null, 1000], [$this->skins->ownedBy($player), $player->skin, $player->kado_points]);
        $this->assertSame(0, UserNotification::query()->count());
    }

    public function test_the_skin_of_a_level_removed_is_shown_as_removed(): void
    {
        $this->skins->grant($this->player, 'encre', $this->level('Interwheel', 'Plus haut que haut'));
        $this->skins->equip($this->player, 'encre');
        $row = $this->row('encre', SkinOrigin::ACHIEVEMENT);

        $this->skinsOfPlayer()
            ->callAction(TestAction::make('revokeSkin')->table($row))
            ->assertTableColumnStateSet('state', 'Retiré', $row->fresh())
            ->assertActionHidden(TestAction::make('revokeSkin')->table($row->fresh()));
        $this->assertNull($this->player->fresh()->skin);

        // given again and worn: the row of the level is still the one removed
        $this->skins->grant($this->player, 'encre', $this->admin);
        $this->skins->equip($this->player, 'encre');
        $this->skinsOfPlayer()
            ->assertTableColumnStateSet('state', 'Retiré', $row->fresh())
            ->assertTableColumnStateSet('state', 'Porté', $this->row('encre', SkinOrigin::ADMIN));
    }

    // ---------------------------------------------------------------- the history of his Kado points

    public function test_a_skin_bought_is_named_in_the_history_of_the_points(): void
    {
        $this->setSettings(SkinSettings::class, ['enabled' => true, 'prices' => ['splash' => 2000], 'for_sale' => ['splash' => true]]);
        $this->skins->buy($this->player, 'splash');

        Livewire::test(UserPointsRelationManager::class, ['ownerRecord' => $this->player->fresh(), 'pageClass' => EditUser::class])
            ->assertOk()
            ->assertSee('Achat de skin de pseudo')
            ->assertSee('Skin de pseudo : Splash');
    }
}
