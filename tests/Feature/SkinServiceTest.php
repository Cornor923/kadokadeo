<?php

namespace Tests\Feature;

use App\Enums\KadoPointReason;
use App\Enums\NotificationType;
use App\Enums\SkinOrigin;
use App\Events\NotificationReceived;
use App\Exceptions\SkinException;
use App\Models\Achievement;
use App\Models\AchievementLevel;
use App\Models\Period;
use App\Models\User;
use App\Models\UserNotification;
use App\Models\UserSkin;
use App\Services\SkinService;
use App\Settings\SkinSettings;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

// the skins of the names (App\Services\SkinService): bought, given by an admin or by the levels of the achievements
class SkinServiceTest extends TestCase
{
    use RefreshDatabase;

    private SkinService $skins;

    private User $player;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setSettings(SkinSettings::class, ['enabled' => true]);
        $this->skins = app(SkinService::class);
        $this->player = User::factory()->create(['kado_points' => 3000]);
        $this->admin = User::factory()->create(['is_admin' => true]);
    }

    /** @return list<AchievementLevel> */
    private function levels(int $count): array
    {
        $achievement = Achievement::query()->create(['key' => 'skins', 'category' => 'game', 'progress_scope' => 'lifetime']);

        return array_map(
            fn (int $level) => AchievementLevel::query()->create(['achievement_id' => $achievement->id, 'level' => $level, 'target' => $level, 'reward' => 0]),
            range(1, $count),
        );
    }

    private function assertRefused(string $message, callable $action): void
    {
        try {
            $action();
        } catch (SkinException $e) {
            $this->assertSame(__("server.skins.{$message}"), $e->getMessage());

            return;
        }
        $this->fail("Not refused ({$message}).");
    }

    private function originsOf(User $player): array
    {
        return UserSkin::query()->where('user_id', $player->id)->orderBy('id')->get()
            ->map(fn (UserSkin $row) => [$row->skin, $row->origin, $row->source_id])->all();
    }

    private function withdrawFromCatalogue(string $skin): void
    {
        config(['kado.skins' => array_diff_key(config('kado.skins'), [$skin => true])]);
    }

    // ---------------------------------------------------------------- buy

    public function test_a_skin_bought_is_paid_and_worn_at_once(): void
    {
        $this->skins->buy($this->player, 'splash');

        $this->assertSame([1000, 'splash'], [$this->player->kado_points, $this->player->skin]);
        $fresh = $this->player->fresh();
        $this->assertSame([1000, 'splash'], [$fresh->kado_points, $fresh->skin]);
        $this->assertSame([['splash', SkinOrigin::PURCHASE, 0]], $this->originsOf($this->player));
        $paid = $this->player->userPoints()->sole();
        $this->assertSame([-2000, KadoPointReason::SKIN_PURCHASE->value, 'skin', 'splash'], [$paid->delta, $paid->reason, $paid->source_type, $paid->source_id]);
        // he knows it: no notification
        $this->assertSame(0, UserNotification::query()->count());
    }

    public function test_a_skin_above_the_balance_is_refused(): void
    {
        $this->assertRefused('not_enough_points', fn () => $this->skins->buy($this->player, 'lave'));

        $fresh = $this->player->fresh();
        $this->assertSame([3000, null], [$fresh->kado_points, $fresh->skin]);
        $this->assertSame([], $this->originsOf($this->player));
    }

    public function test_a_skin_owned_is_not_bought_again_however_it_was_got(): void
    {
        $this->skins->grant($this->player, 'splash', $this->admin);

        $this->assertRefused('already_owned', fn () => $this->skins->buy($this->player, 'splash'));
        $this->assertSame(3000, $this->player->fresh()->kado_points);
    }

    public function test_a_skin_not_for_sale_is_not_bought(): void
    {
        $this->assertRefused('not_for_sale', fn () => $this->skins->buy($this->player, 'premium'));
        $this->assertRefused('not_for_sale', fn () => $this->skins->buy($this->player, 'nope'));

        $this->withdrawFromCatalogue('splash');
        $this->assertRefused('not_for_sale', fn () => $this->skins->buy($this->player, 'splash'));
        $this->assertSame([], $this->originsOf($this->player));
    }

    // the owners keep their skin, at no cost
    public function test_the_end_of_a_sale_or_a_new_price_changes_nothing_for_the_owners(): void
    {
        $this->skins->buy($this->player, 'splash');
        $this->skins->unequip($this->player);
        $this->setSettings(SkinSettings::class, ['prices' => ['splash' => 9000], 'for_sale' => ['splash' => false]]);

        $this->skins->equip($this->player, 'splash');

        $this->assertSame('splash', $this->skins->shown($this->player->fresh()->skin));
        $this->assertSame(1000, $this->player->fresh()->kado_points);
    }

    // ---------------------------------------------------------------- equip

    public function test_only_a_skin_owned_is_worn(): void
    {
        $this->assertRefused('not_owned', fn () => $this->skins->equip($this->player, 'encre'));

        $this->skins->grant($this->player, 'encre', $this->admin);
        $this->assertNull($this->player->fresh()->skin);
        $this->skins->equip($this->player, 'encre');
        $this->assertSame(['encre', 'encre'], [$this->player->skin, $this->player->fresh()->skin]);

        $this->skins->unequip($this->player);
        $this->assertSame([null, null], [$this->player->skin, $this->player->fresh()->skin]);
        $this->assertTrue($this->skins->owns($this->player, 'encre'));
    }

    // a skin removed from the code: the rows stay, nothing shows it nor breaks
    public function test_a_skin_withdrawn_from_the_catalogue_is_neither_shown_nor_worn(): void
    {
        $this->skins->buy($this->player, 'splash');
        $this->skins->grant($this->player, 'encre', $this->admin);
        $this->withdrawFromCatalogue('splash');

        $this->assertNull($this->skins->shown('splash'));
        $this->assertSame(['encre'], $this->skins->ownedBy($this->player));
        $this->assertFalse($this->skins->owns($this->player, 'splash'));
        $this->assertRefused('not_owned', fn () => $this->skins->equip($this->player, 'splash'));
        $this->assertFalse($this->skins->grant($this->player, 'splash', $this->admin));

        $this->skins->revoke($this->player, 'splash');
        $this->assertNull($this->player->fresh()->skin);
    }

    // ---------------------------------------------------------------- grant, takeBack, revoke

    // once by source: a level reached again, a double click of an admin
    public function test_a_skin_is_given_once_by_source(): void
    {
        [$first, $second] = $this->levels(2);

        $this->assertTrue($this->skins->grant($this->player, 'encre', $first));
        $this->assertFalse($this->skins->grant($this->player, 'encre', $first));
        $this->assertTrue($this->skins->grant($this->player, 'encre', $second));
        $this->assertTrue($this->skins->grant($this->player, 'encre', $this->admin));
        $this->assertFalse($this->skins->grant($this->player, 'encre', $this->admin));

        $this->assertSame([
            ['encre', SkinOrigin::ACHIEVEMENT, $first->id],
            ['encre', SkinOrigin::ACHIEVEMENT, $second->id],
            ['encre', SkinOrigin::ADMIN, $this->admin->id],
        ], $this->originsOf($this->player));
        $this->assertSame(['encre'], $this->skins->ownedBy($this->player));
    }

    // the key of the table, whatever the code does
    public function test_two_rows_of_a_purchase_are_impossible(): void
    {
        $row = ['user_id' => $this->player->id, 'skin' => 'splash', 'origin' => SkinOrigin::PURCHASE];
        UserSkin::query()->create($row);

        $this->expectException(UniqueConstraintViolationException::class);
        UserSkin::query()->create($row);
    }

    public function test_a_skin_taken_back_stays_while_another_source_gives_it(): void
    {
        [$first, $second] = $this->levels(2);
        $this->skins->grant($this->player, 'encre', $first);
        $this->skins->grant($this->player, 'encre', $second);
        $this->skins->equip($this->player, 'encre');

        $this->skins->takeBack($this->player, $first);
        $this->assertSame('encre', $this->player->fresh()->skin);

        $this->skins->takeBack($this->player, $second);
        $this->skins->takeBack($this->player, $second);
        $this->assertSame([null, null], [$this->player->skin, $this->player->fresh()->skin]);
        $this->assertSame([], $this->originsOf($this->player));
    }

    public function test_a_level_lost_does_not_take_back_a_skin_bought_nor_the_one_worn(): void
    {
        [$level] = $this->levels(1);
        $this->skins->grant($this->player, 'piou-frais', $level);
        $this->skins->grant($this->player, 'splash', $level);
        $this->skins->takeBack($this->player, $level);
        $this->skins->buy($this->player, 'splash');
        $this->skins->grant($this->player, 'splash', $level);
        $this->skins->grant($this->player, 'piou-frais', $level);

        $this->skins->takeBack($this->player, $level);

        $this->assertSame('splash', $this->player->fresh()->skin);
        $this->assertSame([['splash', SkinOrigin::PURCHASE, 0]], $this->originsOf($this->player));
    }

    // a level and an admin of the same id, or another player: not the same source
    public function test_only_the_origins_of_the_level_are_taken_back(): void
    {
        [$level] = $this->levels(1);
        $sameId = User::query()->find($level->id) ?? User::factory()->create(['id' => $level->id]);
        $this->skins->grant($this->player, 'encre', $sameId);
        $this->skins->grant($this->admin, 'encre', $level);

        $this->skins->takeBack($this->player, $level);

        $this->assertTrue($this->skins->owns($this->player, 'encre'));
        $this->assertTrue($this->skins->owns($this->admin, 'encre'));
    }

    public function test_an_admin_removes_every_origin_without_a_refund(): void
    {
        [$level] = $this->levels(1);
        $this->skins->buy($this->player, 'splash');
        $this->skins->grant($this->player, 'splash', $level);
        $this->skins->grant($this->player, 'encre', $level);

        $this->skins->revoke($this->player, 'splash');

        $this->assertSame([null, 1000], [$this->player->fresh()->skin, $this->player->fresh()->kado_points]);
        $this->assertSame(['encre'], $this->skins->ownedBy($this->player));

        // another one worn stays worn; the one removed can be given again
        $this->skins->equip($this->player, 'encre');
        $this->assertTrue($this->skins->grant($this->player, 'splash', $this->admin));
        $this->skins->revoke($this->player, 'splash');
        $this->assertSame('encre', $this->player->fresh()->skin);
    }

    // a level already reached gives nothing again after an admin removed its skin; another source still does
    public function test_a_skin_removed_by_an_admin_is_not_given_again_by_its_level(): void
    {
        [$level, $other] = $this->levels(2);
        $this->skins->grant($this->player, 'splash', $level);
        $this->skins->revoke($this->player, 'splash');

        $this->assertFalse($this->skins->grant($this->player, 'splash', $level));
        $this->assertFalse($this->skins->owns($this->player, 'splash'));
        $this->assertSame([], $this->skins->ownedBy($this->player));

        $this->assertTrue($this->skins->grant($this->player, 'splash', $other));
        $this->assertTrue($this->skins->owns($this->player, 'splash'));
        $this->skins->takeBack($this->player, $other);
        $this->assertFalse($this->skins->owns($this->player, 'splash'));
    }

    // bought or given, removed, then a level he already had gets this skin: it is not given back to him
    public function test_a_skin_removed_by_an_admin_is_not_given_by_a_level_already_reached(): void
    {
        [$level] = $this->levels(1);
        $other = User::factory()->create();
        foreach ([$this->player, $this->admin, $other] as $user) {
            $user->achievementProgress()->create(['achievement_id' => $level->achievement_id, 'scope_key' => 'lifetime', 'current_value' => 10, 'completed_level' => $level->level, 'state' => []]);
        }
        $this->skins->buy($this->player, 'splash');
        $this->skins->revoke($this->player, 'splash');
        $this->skins->grant($other, 'splash', $this->admin);
        $this->skins->revoke($other, 'splash');

        $this->assertSame([$this->admin->id], $this->skins->receivers($level, 'splash')->pluck('id')->all());
    }

    public function test_a_skin_removed_by_an_admin_can_be_bought_and_given_again(): void
    {
        $this->skins->buy($this->player, 'splash');
        $this->skins->revoke($this->player, 'splash');
        $this->player->update(['kado_points' => 2000]);

        $this->skins->buy($this->player, 'splash');
        $this->assertSame([0, 'splash'], [$this->player->fresh()->kado_points, $this->player->fresh()->skin]);
        $this->assertSame([['splash', SkinOrigin::PURCHASE, 0]], $this->originsOf($this->player));

        $this->skins->grant($this->player, 'encre', $this->admin);
        $this->skins->revoke($this->player, 'encre');
        $this->assertTrue($this->skins->grant($this->player, 'encre', $this->admin));
        $this->assertSame(['splash', 'encre'], $this->skins->ownedBy($this->player));
    }

    // the level lost (a run found cheated), then reached again (the run restored)
    public function test_a_skin_removed_by_an_admin_does_not_come_back_with_its_level_reached_again(): void
    {
        [$level] = $this->levels(1);
        $this->skins->grant($this->player, 'splash', $level);
        $this->skins->revoke($this->player, 'splash');

        $this->skins->takeBack($this->player, $level);

        $this->assertFalse($this->skins->grant($this->player, 'splash', $level));
        $this->assertFalse($this->skins->owns($this->player, 'splash'));
    }

    // « Réinitialiser ligues et points Kado »
    public function test_the_reset_of_the_kado_points_keeps_the_skins(): void
    {
        $this->travelTo('2027-01-01 09:00:00');
        Period::factory()->create(['start_at' => '2026-12-28 00:00:00', 'end_at' => '2027-01-10 23:59:59']);
        $this->skins->buy($this->player, 'splash');

        $this->artisan('kado:reset-leagues-and-points')->assertSuccessful();

        $this->assertSame([0, 'splash'], [$this->player->fresh()->kado_points, $this->player->fresh()->skin]);
        $this->assertTrue($this->skins->owns($this->player, 'splash'));
    }

    // ---------------------------------------------------------------- notification

    public function test_the_player_is_told_of_a_skin_received(): void
    {
        Event::fake([NotificationReceived::class]);

        $this->skins->grant($this->player, 'chouquette', $this->admin);
        // the same one from another source: nothing new for him
        $this->skins->grant($this->player, 'chouquette', $this->levels(1)[0]);

        Event::assertDispatchedTimes(NotificationReceived::class, 1);
        $this->assertSame(NotificationType::SKIN_RECEIVED, UserNotification::query()->where('user_id', $this->player->id)->sole()->type);
        Sanctum::actingAs($this->player);
        $this->getJson('/api/notifications')->assertOk()
            ->assertJsonPath('data.0.type', 'skin_received')
            ->assertJsonPath('data.0.skin', 'chouquette')
            ->assertJsonPath('data.0.actor', null);

        $this->setSettings(SkinSettings::class, ['enabled' => false]);
        $this->getJson('/api/notifications')->assertOk()->assertJsonPath('data.0.skin', null);

        $this->setSettings(SkinSettings::class, ['enabled' => true]);
        $this->withdrawFromCatalogue('chouquette');
        $this->getJson('/api/notifications')->assertOk()->assertJsonPath('data.0.skin', null);
    }

    // ---------------------------------------------------------------- switch

    public function test_the_switch_off_blocks_the_choice_not_the_gifts(): void
    {
        $this->skins->buy($this->player, 'splash');
        $this->setSettings(SkinSettings::class, ['enabled' => false]);

        $this->assertRefused('disabled', fn () => $this->skins->buy($this->player, 'piou-frais'));
        $this->assertRefused('disabled', fn () => $this->skins->equip($this->player, 'splash'));
        $this->assertNull($this->skins->shown('splash'));

        $this->assertTrue($this->skins->grant($this->player, 'encre', $this->admin));
        $this->assertTrue($this->skins->owns($this->player, 'encre'));
        $this->assertSame(0, UserNotification::query()->count());
        $this->assertSame('splash', $this->player->fresh()->skin);
    }
}
