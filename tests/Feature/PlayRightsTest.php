<?php

namespace Tests\Feature;

use App\Enums\ClanActionType;
use App\Events\UserCountersChanged;
use App\Exceptions\NoPlayLeftException;
use App\Models\ClanAction;
use App\Models\User;
use App\Services\PlayRights;
use App\Settings\ClanSettings;
use App\Settings\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

// the « parties » a run takes when it begins (PlayRights::charge), and the games of the day given to the players
class PlayRightsTest extends TestCase
{
    use RefreshDatabase;

    private function counters(User $user): array
    {
        return User::query()->whereKey($user->id)->first(PlayRights::COUNTERS)->only(PlayRights::COUNTERS);
    }

    public function test_each_run_takes_its_own_games(): void
    {
        $this->setSettings(SiteSettings::class, ['games_per_day' => 5]);
        $user = User::factory()->create(['kado_games' => 1, 'clan_attack_games' => 1, 'clan_games' => 1]);
        $rights = app(PlayRights::class);
        Event::fake([UserCountersChanged::class]);

        // a mission step is free, an attack takes the free attack game first, then a paid clan game
        $rights->charge($user, new ClanAction(['type' => ClanActionType::MISSION]));
        $rights->charge($user, new ClanAction(['type' => ClanActionType::ATTACK]));
        $rights->charge($user, new ClanAction(['type' => ClanActionType::DEFENSE]));
        $rights->charge($user, null);

        $this->assertSame(['kado_games' => 0, 'clan_games' => 0, 'clan_attack_games' => 0], $this->counters($user));
        Event::assertDispatchedTimes(UserCountersChanged::class, 3);
    }

    public function test_a_run_without_its_game_is_refused_and_takes_nothing(): void
    {
        $this->setSettings(SiteSettings::class, ['games_per_day' => 5]);
        $user = User::factory()->create(['kado_games' => 0, 'clan_attack_games' => 0, 'clan_games' => 0]);
        $rights = app(PlayRights::class);

        foreach ([null, new ClanAction(['type' => ClanActionType::ATTACK])] as $action) {
            try {
                $rights->charge($user, $action);
                $this->fail('The run should be refused.');
            } catch (NoPlayLeftException $e) {
                $this->assertSame(__($action ? 'server.runs.no_clan_games_left' : 'server.runs.no_games_left'), $e->getMessage());
            }
        }
        $this->assertFalse($rights->canPlay($user));
        $this->assertFalse($rights->canPlayClanRun($user));
    }

    public function test_the_games_of_the_day_are_given_to_every_player_and_to_a_new_one(): void
    {
        $this->setSettings(SiteSettings::class, ['games_per_day' => 7]);
        $this->setSettings(ClanSettings::class, ['attack_games_per_day' => 3]);
        $user = User::factory()->create(['kado_games' => 0, 'clan_attack_games' => 0, 'clan_games' => 2]);

        app(PlayRights::class)->grantDaily();

        // the paid clan games stay
        $this->assertSame(['kado_games' => 7, 'clan_games' => 2, 'clan_attack_games' => 3], $this->counters($user));

        $new = User::factory()->make();
        app(PlayRights::class)->grantFirst($new);
        $this->assertSame([7, 3], [$new->kado_games, $new->clan_attack_games]);
    }
}
