<?php

namespace Tests\Feature;

use App\Filament\Resources\Games\Pages\EditGame;
use App\Filament\Resources\Games\RelationManagers\AchievementsRelationManager;
use App\Jobs\GiveLevelSkin;
use App\Models\Achievement;
use App\Models\AchievementLevel;
use App\Models\Game;
use App\Models\User;
use App\Models\UserAchievementProgress;
use App\Models\UserSkin;
use App\Services\SkinService;
use App\Settings\SkinSettings;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

// the skin of a level of an achievement, chosen on the page of its game: the players who have the level receive it once
// the admin confirmed how many they are
class AchievementSkinAdminTest extends TestCase
{
    use RefreshDatabase;

    private Achievement $achievement;

    /** @var list<User> */
    private array $players;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->setSettings(SkinSettings::class, ['enabled' => true]);
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $this->achievement = Game::factory()->create()->achievements()->create(['key' => 'height', 'category' => 'game', 'progress_scope' => 'lifetime']);
        foreach ([1, 2, 3] as $level) {
            $this->achievement->levels()->create(['level' => $level, 'target' => $level * 10, 'reward' => 5]);
        }
        // the levels 1, 2 and 2
        $this->players = User::factory()->count(3)->create()->all();
        foreach ([1, 2, 2] as $index => $completed) {
            UserAchievementProgress::query()->create(['user_id' => $this->players[$index]->id, 'achievement_id' => $this->achievement->id, 'scope_key' => 'lifetime', 'current_value' => 1, 'completed_level' => $completed]);
        }
    }

    private function level(int $level): AchievementLevel
    {
        return $this->achievement->levels()->where('level', $level)->sole();
    }

    private function form(): Testable
    {
        return Livewire::test(AchievementsRelationManager::class, ['ownerRecord' => $this->achievement->game, 'pageClass' => EditGame::class])
            ->mountAction(TestAction::make('edit')->table($this->achievement));
    }

    private function set(Testable $form, string $item, string $field, mixed $value): Testable
    {
        return $form->set("mountedActions.0.data.levels.{$item}.{$field}", $value);
    }

    private function item(int $level): string
    {
        return "record-{$this->level($level)->id}";
    }

    private function owners(string $skin): array
    {
        return array_values(array_filter(array_map(fn (User $player) => app(SkinService::class)->owns($player, $skin) ? $player->id : null, $this->players)));
    }

    public function test_the_gift_is_announced_then_confirmed(): void
    {
        $form = $this->set($this->form(), $this->item(2), 'skin', 'encre')
            ->assertMountedActionModalSee('2 joueurs recevront ce skin')
            ->callMountedAction()
            ->assertHasActionErrors(["levels.{$this->item(2)}.give_skin" => 'accepted']);
        $this->assertNull($this->level(2)->skin);

        $this->set($form, $this->item(2), 'give_skin', true)
            ->callMountedAction()
            ->assertHasNoActionErrors()
            ->assertNotified('« Encre » : 2 joueurs vont le recevoir.');

        $this->assertSame('encre', $this->level(2)->skin);
        $this->assertSame([$this->players[1]->id, $this->players[2]->id], $this->owners('encre'));
    }

    // another skin, or another number: another count
    public function test_a_change_after_the_confirmation_asks_again(): void
    {
        $form = $this->set($this->form(), $this->item(2), 'skin', 'encre');
        $this->set($form, $this->item(2), 'give_skin', true);
        $this->set($form, $this->item(2), 'skin', 'lave')->callMountedAction()->assertHasActionErrors();
        $this->set($form, $this->item(2), 'give_skin', true);
        $this->set($form, $this->item(2), 'level', 1)->assertMountedActionModalSee('3 joueurs recevront ce skin')->callMountedAction()->assertHasActionErrors();
        $this->set($form, $this->item(2), 'level', 4)->callMountedAction()->assertHasNoActionErrors();

        // nobody has the level 4
        $this->assertSame([], $this->owners('lave'));
    }

    public function test_nothing_is_asked_when_nobody_has_the_level(): void
    {
        Queue::fake();
        $this->set($this->form(), $this->item(3), 'skin', 'encre')
            ->assertMountedActionModalDontSee('ce skin dès')
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $this->assertSame('encre', $this->level(3)->skin);
        Queue::assertNothingPushed();
    }

    // the skin stays the same: a level renumbered, with another target, gives nothing and takes nothing
    public function test_the_other_changes_of_a_level_give_nothing(): void
    {
        $this->level(3)->update(['skin' => 'encre']);
        app(SkinService::class)->grant($this->players[0], 'encre', $this->level(3));
        $this->level(1)->delete();
        $form = $this->form();
        $this->set($form, $this->item(3), 'target', 5);
        $this->set($form, $this->item(3), 'level', 1)
            ->assertMountedActionModalDontSee('ce skin dès')
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $this->assertSame('encre', $this->level(1)->skin);
        $this->assertSame([$this->players[0]->id], $this->owners('encre'));
    }

    public function test_another_skin_or_none_takes_nothing_back(): void
    {
        $level = $this->level(2);
        $level->update(['skin' => 'encre']);
        app(SkinService::class)->grant($this->players[1], 'encre', $level);
        // removed by an admin: not counted, not given
        app(SkinService::class)->grant($this->players[2], 'lave', $level);
        app(SkinService::class)->revoke($this->players[2], 'lave');

        $form = $this->set($this->form(), $this->item(2), 'skin', 'lave')->assertMountedActionModalSee('1 joueur recevra ce skin');
        $this->set($form, $this->item(2), 'give_skin', true)->callMountedAction()->assertHasNoActionErrors();
        $this->assertSame([[$this->players[1]->id], [$this->players[1]->id]], [$this->owners('encre'), $this->owners('lave')]);

        $this->set($this->form(), $this->item(2), 'skin', null)->callMountedAction()->assertHasNoActionErrors();
        $this->assertNull($this->level(2)->skin);
        $this->assertSame([[$this->players[1]->id], [$this->players[1]->id]], [$this->owners('encre'), $this->owners('lave')]);
    }

    // a level deleted and created again in the form: its players have the level, they are announced as well
    public function test_a_level_created_in_the_form_with_a_skin_asks_too(): void
    {
        $this->level(2)->delete();
        $form = $this->form()->set('mountedActions.0.data.levels.new', ['level' => 2, 'target' => 25, 'reward' => 5, 'skin' => 'encre', 'title' => null, 'description' => null])
            ->assertMountedActionModalSee('2 joueurs recevront ce skin')
            ->callMountedAction()
            ->assertHasActionErrors();

        $this->set($form, 'new', 'give_skin', true)->callMountedAction()->assertHasNoActionErrors();

        $this->assertSame([$this->players[1]->id, $this->players[2]->id], $this->owners('encre'));
        $this->assertSame([$this->level(2)->id], UserSkin::query()->distinct()->pluck('source_id')->all());
    }

    // two levels of the same number: refused by the database, nothing saved. The links must not be there without their gifts
    public function test_a_failed_save_links_nothing(): void
    {
        $form = $this->set($this->form(), $this->item(2), 'skin', 'encre');
        $this->set($form, $this->item(2), 'give_skin', true);
        $this->set($form, $this->item(3), 'level', 1);

        $this->assertThrows(fn () => $form->callMountedAction(), UniqueConstraintViolationException::class);

        $this->assertNull($this->level(2)->skin);
        $this->assertSame([], $this->owners('encre'));
    }

    public function test_a_level_with_a_skin_withdrawn_from_the_catalogue_is_still_saved(): void
    {
        Queue::fake();
        $this->level(2)->update(['skin' => 'encre']);
        config(['kado.skins' => array_diff_key(config('kado.skins'), ['encre' => true])]);

        $this->set($this->form()->assertMountedActionModalSee('encre (hors catalogue)'), $this->item(2), 'reward', 50)
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $this->assertSame(['encre', 50], [$this->level(2)->skin, $this->level(2)->reward]);
        Queue::assertNotPushed(GiveLevelSkin::class);
    }
}
