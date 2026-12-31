<?php

namespace Tests\Feature;

use App\Enums\ClanRole;
use App\Enums\NotificationType;
use App\Events\ClanUpdated;
use App\Exceptions\ClanException;
use App\Filament\Resources\Clans\Pages\CreateClan;
use App\Filament\Resources\Clans\Pages\EditClan;
use App\Filament\Resources\Clans\RelationManagers\MembersRelationManager;
use App\Filament\Resources\Clans\Schemas\ClanForm;
use App\Models\Clan;
use App\Models\ClanAction;
use App\Models\ClanApplication;
use App\Models\Game;
use App\Models\Period;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\ClanService;
use App\Settings\ClanSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Tests\TestCase;

// the admin creates clans and chooses their members (App\Services\ClanService::*ByAdmin), clans on or off (off here)
class ClanAdminMembersTest extends TestCase
{
    use RefreshDatabase;

    private Period $period;

    protected function setUp(): void
    {
        parent::setUp();
        $this->period = Period::factory()->create(['start_at' => now()->subDay()->startOfDay(), 'end_at' => now()->addDays(12)->endOfDay()]);
        $this->setSettings(ClanSettings::class, ['creation_price' => 5000, 'application_price' => 100, 'max_members' => 4]);
        $this->actingAs(User::factory()->create(['is_admin' => true]));
    }

    private function members(Clan $clan)
    {
        return Livewire::test(MembersRelationManager::class, ['ownerRecord' => $clan, 'pageClass' => EditClan::class]);
    }

    // an application waiting, its Kado points spent
    private function applying(User $player, ?Clan $to = null): ClanApplication
    {
        $player->update(['kado_points' => $player->kado_points + 100]);

        return app(ClanService::class)->apply($player, $to ?? Clan::factory()->withLeader()->create(), null);
    }

    private function notified(User $player, NotificationType $type, Clan $clan): bool
    {
        return UserNotification::query()->where('user_id', $player->id)->where('type', $type)->where('clan_id', $clan->id)->whereNull('actor_id')->exists();
    }

    public function test_the_pages_show_the_new_actions(): void
    {
        $clan = Clan::factory()->withLeader()->create();
        $this->get('/admin/clans/list')->assertOk()->assertSee('Créer un clan')->assertSee(url('/admin/clans/list/create'));
        $this->get('/admin/clans/list/create')->assertOk()->assertSee('Chef de clan')->assertDontSee('Coffre (parties de clan)');
        $this->get("/admin/clans/list/{$clan->id}/edit")->assertOk()->assertSee('Coffre (parties de clan)');
        $this->members($clan)->assertTableActionVisible('add');
    }

    public function test_the_admin_creates_a_clan_for_free_with_a_leader(): void
    {
        $leader = User::factory()->create(['display_name' => 'Chef']);
        $application = $this->applying($leader);

        Livewire::test(CreateClan::class)
            ->fillForm(['name' => 'Les Piou', 'leader_id' => $leader->id, 'is_recruiting' => false, 'description' => 'Bienvenue'])
            ->call('create')
            ->assertHasNoFormErrors();

        $clan = Clan::query()->where('name', 'Les Piou')->sole();
        $this->assertSame($leader->id, $clan->leader_id);
        $this->assertFalse($clan->is_recruiting);
        $this->assertSame('Bienvenue', $clan->description);
        $this->assertSame([$leader->id], $clan->members()->pluck('user_id')->all());
        $this->assertNull($clan->members()->value('joined_period_id'));
        // free; his application cancelled and paid back
        $this->assertSame(100, $leader->fresh()->kado_points);
        $this->assertDatabaseMissing('user_points', ['user_id' => $leader->id, 'reason' => 'clan creation']);
        $this->assertSame(ClanApplication::CANCELLED, $application->fresh()->status);
        $this->assertTrue($this->notified($leader, NotificationType::CLAN_ADDED, $clan));
    }

    public function test_a_clan_is_not_created_for_a_player_already_in_one(): void
    {
        $other = Clan::factory()->withLeader()->create();
        $member = User::factory()->create(['display_name' => 'Pris']);
        $other->members()->create(['user_id' => $member->id]);

        // not offered
        $this->assertArrayNotHasKey($member->id, ClanForm::playersWithoutClan('Pris'));
        $free = User::factory()->create(['display_name' => 'Prisca']);
        $this->assertSame([$free->id => 'Prisca'], ClanForm::playersWithoutClan('pris'));

        Livewire::test(CreateClan::class)
            ->fillForm(['name' => 'Les Piou', 'leader_id' => $member->id])
            ->call('create')
            ->assertNotified('Pris fait déjà partie d\'un clan.');
        $this->assertFalse(Clan::query()->where('name', 'Les Piou')->exists());
        $this->assertSame($other->id, $member->clanMember->clan_id);
    }

    public function test_the_admin_adds_members_who_can_leave_at_once(): void
    {
        Event::fake([ClanUpdated::class]);
        $clan = Clan::factory()->withLeader()->create();
        $first = User::factory()->create();
        $second = User::factory()->create();
        $application = $this->applying($second);

        $this->members($clan)
            ->callTableAction('add', data: ['user_ids' => [$first->id, $second->id]])
            ->assertHasNoTableActionErrors()
            ->assertNotified('Membres ajoutés.');

        $this->assertEqualsCanonicalizing([$clan->leader_id, $first->id, $second->id], $clan->members()->pluck('user_id')->all());
        $this->assertSame(ClanRole::MEMBER, $first->clanMember->role);
        $this->assertSame(ClanApplication::CANCELLED, $application->fresh()->status);
        $this->assertSame(100, $second->fresh()->kado_points);
        $this->assertTrue($this->notified($first, NotificationType::CLAN_ADDED, $clan));
        $this->assertTrue($this->notified($second, NotificationType::CLAN_ADDED, $clan));
        Event::assertDispatched(ClanUpdated::class, fn (ClanUpdated $e) => $e->broadcastOn()->name === "private-clans.{$clan->id}");

        // not a new member of the period: he leaves when he wants
        app(ClanService::class)->leave($first);
        $this->assertNull($first->fresh()->clanMember);
    }

    public function test_the_members_are_added_all_or_none(): void
    {
        $clan = Clan::factory()->withLeader()->create();
        $taken = User::factory()->create(['display_name' => 'Pris']);
        Clan::factory()->withLeader()->create()->members()->create(['user_id' => $taken->id]);
        $free = User::factory()->create();

        $this->members($clan)
            ->callTableAction('add', data: ['user_ids' => [$free->id, $taken->id]])
            ->assertNotified('Pris fait déjà partie d\'un clan.');
        $this->assertSame(1, $clan->members()->count());

        // ClanSettings::$max_members (4): 1 + 4 is too many
        $this->members($clan)
            ->callTableAction('add', data: ['user_ids' => User::factory()->count(4)->create()->pluck('id')->all()])
            ->assertNotified('Un clan ne peut pas dépasser 4 membres (« Clans > Paramètres »).');
        $this->assertSame(1, $clan->members()->count());
        $this->assertFalse(UserNotification::query()->where('type', NotificationType::CLAN_ADDED)->exists());
    }

    public function test_the_admin_removes_a_new_member_but_not_the_leader(): void
    {
        $clan = Clan::factory()->withLeader()->create();
        $member = User::factory()->create();
        // joined this period: he could not leave nor be excluded by the clan
        $row = $clan->members()->create(['user_id' => $member->id, 'joined_period_id' => $this->period->id]);
        $game = Game::factory()->create();
        $asked = ClanAction::query()->create(['clan_id' => $clan->id, 'user_id' => $member->id, 'game_id' => $game->id, 'type' => 'mission']);

        $this->members($clan)
            ->assertTableActionHidden('remove', $clan->leader->clanMember)
            ->callTableAction('remove', $row)
            ->assertNotified('Membre retiré du clan.');

        $this->assertNull($member->fresh()->clanMember);
        $this->assertModelMissing($asked);
        $this->assertTrue($this->notified($member, NotificationType::CLAN_REMOVED, $clan));

        $this->expectException(ClanException::class);
        app(ClanService::class)->removeMemberByAdmin($clan, $clan->leader);
    }

    public function test_the_admin_names_and_unnames_a_right_hand(): void
    {
        $clan = Clan::factory()->withLeader()->create();
        $row = $clan->members()->create(['user_id' => User::factory()->create()->id]);

        $this->members($clan)
            ->assertTableActionHidden('role', $clan->leader->clanMember)
            ->callTableAction('role', $row)
            ->assertNotified('Nommé bras droit.');
        $this->assertSame(ClanRole::RIGHT_HAND, $row->fresh()->role);

        $this->members($clan)->callTableAction('role', $row)->assertNotified('Rendu simple membre.');
        $this->assertSame(ClanRole::MEMBER, $row->fresh()->role);
    }

    public function test_the_leader_changed_on_the_form_gives_the_roles(): void
    {
        $clan = Clan::factory()->withLeader()->create(['name' => 'Les Piou']);
        $former = $clan->leader;
        $member = User::factory()->create();
        $clan->members()->create(['user_id' => $member->id, 'role' => ClanRole::RIGHT_HAND]);

        Livewire::test(EditClan::class, ['record' => $clan->getRouteKey()])
            ->set('data.leader_id', $member->id)
            ->set('data.name', 'Les Piou Piou')
            ->call('save')
            ->assertHasNoErrors();

        $clan->refresh();
        $this->assertSame('Les Piou Piou', $clan->name);
        $this->assertSame($member->id, $clan->leader_id);
        $this->assertSame(ClanRole::MEMBER, $member->clanMember->role);
        $this->assertSame(ClanRole::RIGHT_HAND, $former->clanMember->fresh()->role);
        // no notification, as when a leader gives the leadership
        $this->assertFalse(UserNotification::query()->where('user_id', $member->id)->exists());

        // not a member: refused, nothing changed
        $outsider = User::factory()->create(['display_name' => 'Dehors']);
        try {
            app(ClanService::class)->setLeaderByAdmin($clan, $outsider);
            $this->fail('An outsider was named leader.');
        } catch (ClanException $e) {
            $this->assertSame('Dehors ne fait pas partie de ce clan.', $e->getMessage());
        }
        $this->assertSame($member->id, $clan->fresh()->leader_id);
    }
}
