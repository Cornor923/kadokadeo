<?php

namespace Tests\Feature;

use App\Console\Commands\SendEtwinProgress;
use App\Enums\AchievementCategory;
use App\Enums\BanReason;
use App\Enums\CatalogResult;
use App\Enums\EtwinProgressStatus;
use App\Enums\ProgressResult;
use App\Filament\Pages\ManageEternaltwinSettings;
use App\Models\Achievement;
use App\Models\EtwinCatalogState;
use App\Models\EtwinPlayerProgress;
use App\Models\EtwinProgressState;
use App\Models\Game;
use App\Models\User;
use App\Models\UserAchievementProgress;
use App\Services\CatalogPublisher;
use App\Services\ModerationService;
use App\Services\ProgressSender;
use App\Settings\EternaltwinSettings;
use App\Settings\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\Concerns\FakesEternaltwinActivity;
use Tests\TestCase;

// the progress of the players sent to Eternaltwin, which behaves like the real one (FakesEternaltwinActivity)
class ProgressSenderTest extends TestCase
{
    use FakesEternaltwinActivity;
    use RefreshDatabase;

    private Game $game;

    private Achievement $stars;

    private Achievement $bombs;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.etwin.eternaltwinUrl' => 'http://etwin.test/',
            'services.etwin.oauthId' => 'kadokadeo@clients',
            'services.etwin.oauthSecret' => 'the-secret',
        ]);
        $this->setSettings(EternaltwinSettings::class, ['catalog_enabled' => true, 'progress_enabled' => true]);
        $this->setSettings(SiteSettings::class, ['achievements_enabled' => true]);
        $this->travelTo('2026-12-20 12:00:00');

        $this->game = Game::factory()->create(['name' => 'Alchimie', 'is_active' => true]);
        $this->stars = $this->achievement('stars', $this->game, [10, 100]);
        $this->bombs = $this->achievement('bombs', $this->game, [5]);
        $this->fakeEternaltwin();
        $this->publishCatalog();
    }

    /** @param  list<int>  $targets */
    private function achievement(string $key, ?Game $game, array $targets, string $scope = 'lifetime'): Achievement
    {
        $achievement = Achievement::query()->create(['game_id' => $game?->id, 'key' => $key, 'category' => AchievementCategory::GLOBAL, 'progress_scope' => $scope, 'is_active' => true]);
        foreach ($targets as $i => $target) {
            $achievement->levels()->create(['level' => $i + 1, 'target' => $target, 'reward' => 0]);
        }

        return $achievement;
    }

    private function publishCatalog(): void
    {
        // (a new catalogue is told by its date, in seconds)
        $this->travel(1)->seconds();
        $this->assertSame(CatalogResult::PUBLISHED, app(CatalogPublisher::class)->publish(evenUnchanged: true));
    }

    private function progress(User $user, Achievement $achievement, int $value, string $scope = 'lifetime'): void
    {
        UserAchievementProgress::query()->updateOrCreate(
            ['user_id' => $user->id, 'achievement_id' => $achievement->id, 'scope_key' => $scope],
            ['current_value' => $value],
        );
    }

    // a pass, one minute after the last one
    private function send(bool $everyone = false): ProgressResult
    {
        $this->travel(1)->minutes();

        return app(ProgressSender::class)->send($everyone);
    }

    // a site whose players are imported: nothing left to send
    private function importPast(): void
    {
        $this->send();
        $this->calls = [];
    }

    private function statusOf(User $user): EtwinProgressStatus
    {
        return EtwinPlayerProgress::query()->findOrFail($user->id)->status;
    }

    public function test_the_past_is_imported_silently_and_only_the_id_of_the_player_is_sent(): void
    {
        $user = User::factory()->create();
        $this->progress($user, $this->stars, 120);
        $this->progress($user, $this->bombs, 0);

        $this->assertSame(ProgressResult::SENT, $this->send());

        $this->assertSame(['http://etwin.test/api/v1/activity/stats'], array_column($this->calls, 'url'));
        $this->assertSame(['silent' => true, 'items' => [['user_id' => $user->etwin_id, 'stats' => ['alchimie.stars' => 120]]]], $this->calls[0]['data']);
        $this->assertTrue(Http::recorded()->last()[0]->hasHeader('Authorization', 'Basic '.base64_encode('kadokadeo@clients:the-secret')));
        $this->assertSame(['alchimie.stars 10' => true, 'alchimie.stars 100' => true], $this->goalsOf($user));

        $this->assertSame(ProgressResult::UNCHANGED, $this->send());
        $this->assertCount(1, $this->calls);
    }

    public function test_only_the_players_who_changed_are_sent_and_their_levels_are_told(): void
    {
        [$player, $other] = User::factory()->count(2)->create();
        $this->progress($player, $this->stars, 9);
        $this->progress($other, $this->stars, 50);
        $this->importPast();

        $this->progress($player, $this->stars, 10);
        // the first progress of somebody who just came
        $newcomer = User::factory()->create();
        $this->progress($newcomer, $this->bombs, 5);
        $this->assertSame(ProgressResult::SENT, $this->send());

        $this->assertCount(1, $this->calls);
        $this->assertFalse($this->calls[0]['data']['silent']);
        $this->assertEqualsCanonicalizing([$player->etwin_id, $newcomer->etwin_id], array_column($this->calls[0]['data']['items'], 'user_id'));
        $this->assertSame(['alchimie.stars 10' => false], $this->goalsOf($player));
        $this->assertSame(['alchimie.bombs 5' => false], $this->goalsOf($newcomer));

        // (dated in the overlap of the passes, but sent)
        $this->assertSame(ProgressResult::UNCHANGED, $this->send());
        $this->assertCount(1, $this->calls);
    }

    public function test_a_call_holds_100_players_at_most(): void
    {
        $users = User::factory()->count(101)->create();
        $users->each(fn (User $user) => $this->progress($user, $this->stars, 10));

        $this->send();

        $this->assertSame([100, 1], array_map(fn (array $call) => count($call['data']['items']), $this->calls));
        $this->assertSame(101, EtwinProgressState::current()->sent_count);
    }

    public function test_every_player_is_sent_again_at_night(): void
    {
        [$user, $late] = User::factory()->count(2)->create();
        $this->progress($user, $this->stars, 10);
        $this->progress($late, $this->stars, 1);
        $this->importPast();
        $this->progress($late, $this->stars, 10);
        $this->values = [];
        $this->goals = [];

        $this->travel(1)->minutes();
        $this->artisan(SendEtwinProgress::class, ['--all' => true])->assertSuccessful();

        $this->assertSame(['alchimie.stars 10' => true], $this->goalsOf($user));
        // the levels of the last minute are told even so
        $this->assertSame(['alchimie.stars 10' => false], $this->goalsOf($late));
        $this->assertNotNull(EtwinProgressState::current()->all_sent_at);
    }

    public function test_nothing_is_sent_while_something_is_off_or_no_catalogue_is_accepted(): void
    {
        $this->progress(User::factory()->create(), $this->stars, 10);

        $this->setSettings(EternaltwinSettings::class, ['progress_enabled' => false]);
        $this->assertSame(ProgressResult::DISABLED, $this->send());
        $this->assertNull(EtwinProgressState::current()->result);

        $this->setSettings(EternaltwinSettings::class, ['progress_enabled' => true]);
        $this->setSettings(SiteSettings::class, ['achievements_enabled' => false]);
        $this->assertSame(ProgressResult::ACHIEVEMENTS_DISABLED, $this->send());

        $this->setSettings(SiteSettings::class, ['achievements_enabled' => true]);
        EtwinCatalogState::current()->delete();
        $this->assertSame(ProgressResult::NO_CATALOG, $this->send(everyone: true));
        $this->assertSame(ProgressResult::NO_CATALOG, EtwinProgressState::current()->result);

        $this->assertSame([], $this->calls);
    }

    public function test_what_eternaltwin_would_refuse_is_not_sent(): void
    {
        $user = User::factory()->create();
        $this->progress($user, $this->stars, 10);
        $this->progress($user, $this->achievement('not_published', $this->game, [1]), 3);
        $this->progress($user, $this->achievement('by_period', $this->game, [1], 'per_period'), 3, 'period:1');
        $this->progress(User::factory()->create(['etwin_id' => 'not-an-id']), $this->stars, 10);

        $this->assertSame(ProgressResult::SENT, $this->send());

        $this->assertSame([['user_id' => $user->etwin_id, 'stats' => ['alchimie.stars' => 10]]], $this->calls[0]['data']['items']);
    }

    public function test_an_unknown_player_is_not_an_error_and_their_past_is_silent_once_they_come(): void
    {
        [$known, $unknown] = User::factory()->count(2)->create();
        $this->unknown = [$unknown->etwin_id];
        $this->progress($known, $this->stars, 10);
        $this->progress($unknown, $this->stars, 10);

        $this->assertSame(ProgressResult::SENT, $this->send());
        $state = EtwinProgressState::current();
        $this->assertSame([1, 1, null], [$state->sent_count, $state->unknown_count, $state->error]);
        $this->assertSame(['alchimie.stars 10' => true], $this->goalsOf($known));

        // not asked again while nothing changes
        $this->assertSame(ProgressResult::UNCHANGED, $this->send());
        $this->assertCount(1, $this->calls);

        $this->unknown = [];
        $this->progress($unknown, $this->bombs, 5);
        $this->send();
        $this->assertSame(['alchimie.bombs 5' => true, 'alchimie.stars 10' => true], $this->goalsOf($unknown));

        $this->progress($unknown, $this->stars, 100);
        $this->send();
        $this->assertFalse($this->goalsOf($unknown)['alchimie.stars 100']);
    }

    public function test_the_night_finds_an_unknown_player_who_came_since(): void
    {
        $user = User::factory()->create();
        $this->unknown = [$user->etwin_id];
        $this->progress($user, $this->stars, 10);
        $this->importPast();

        $this->unknown = [];
        $this->send(everyone: true);
        $this->assertSame(['alchimie.stars 10' => true], $this->goalsOf($user));
    }

    public function test_a_player_who_lost_a_level_is_erased_then_sent_again_silently(): void
    {
        $user = User::factory()->create();
        $this->progress($user, $this->stars, 100);
        $this->progress($user, $this->bombs, 5);
        $this->importPast();

        $this->progress($user, $this->stars, 60);
        $this->assertSame(ProgressResult::SENT, $this->send());

        $this->assertSame(['DELETE', 'POST'], array_column($this->calls, 'method'));
        $this->assertSame("http://etwin.test/api/v1/activity/users/{$user->etwin_id}", $this->calls[0]['url']);
        $this->assertSame(['alchimie.bombs 5' => true, 'alchimie.stars 10' => true], $this->goalsOf($user));
        $this->assertSame(1, EtwinProgressState::current()->erased_count);

        // won again: told
        $this->progress($user, $this->stars, 100);
        $this->send();
        $this->assertFalse($this->goalsOf($user)['alchimie.stars 100']);
    }

    public function test_a_lower_value_that_keeps_its_levels_erases_nothing(): void
    {
        $user = User::factory()->create();
        $this->progress($user, $this->stars, 60);
        $this->importPast();

        $this->progress($user, $this->stars, 20);
        $this->send();

        $this->assertSame(['POST'], array_column($this->calls, 'method'));
        $this->assertSame(['alchimie.stars' => 20], $this->values[$user->etwin_id]);

        $this->progress($user, $this->bombs, 4);
        $this->send();
        $this->bombs->progress()->delete();
        $this->send(everyone: true);
        $this->assertSame(['alchimie.stars' => 20, 'alchimie.bombs' => 0], $this->values[$user->etwin_id]);
        $this->assertNotContains('DELETE', array_column($this->calls, 'method'));
    }

    // a run corrected by VerifyRunReplay: taken back, then counted again in the same transaction
    public function test_a_run_corrected_erases_nothing(): void
    {
        $user = User::factory()->create();
        $this->progress($user, $this->stars, 12);
        $this->importPast();

        DB::transaction(function () use ($user) {
            $this->progress($user, $this->stars, 0);
            $this->progress($user, $this->stars, 11);
        });
        $this->send();

        $this->assertSame(['POST'], array_column($this->calls, 'method'));
    }

    public function test_a_progress_deleted_by_an_admin_is_seen_at_night(): void
    {
        $user = User::factory()->create();
        $this->progress($user, $this->stars, 10);
        $this->importPast();

        UserAchievementProgress::query()->delete();
        $this->send(everyone: true);
        $this->assertSame([], $this->goalsOf($user));

        // nothing left to send again: their next level is not their past
        $this->progress($user, $this->bombs, 5);
        $this->send();
        $this->assertSame(['alchimie.bombs 5' => false], $this->goalsOf($user));
    }

    public function test_an_erasure_that_failed_is_done_again_and_what_follows_stays_silent(): void
    {
        Exceptions::fake();
        $user = User::factory()->create();
        $this->progress($user, $this->stars, 100);
        $this->importPast();

        $this->progress($user, $this->stars, 10);
        $this->answer = fn () => Http::response('', 502);
        $this->assertSame(ProgressResult::UNREACHABLE, $this->send());
        $this->assertSame(EtwinProgressStatus::TO_ERASE, $this->statusOf($user));

        // the level is back meanwhile: the erasure may have passed, it is done again
        $this->progress($user, $this->stars, 100);
        $this->answer = fn (Request $request) => $request->method() === 'DELETE' ? null : Http::failedConnection();
        $this->send();
        $this->assertSame([], $this->goalsOf($user));
        $this->send();

        $this->answer = null;
        $this->calls = [];
        $this->assertSame(ProgressResult::SENT, $this->send());
        $this->assertSame(['POST'], array_column($this->calls, 'method'));
        $this->assertSame(['alchimie.stars 10' => true, 'alchimie.stars 100' => true], $this->goalsOf($user));
    }

    // the answer lost: the level unlocked there must not be forgotten here
    public function test_a_level_lost_after_an_answer_that_never_came_is_erased(): void
    {
        Exceptions::fake();
        $user = User::factory()->create();
        $this->importPast();

        $this->progress($user, $this->stars, 10);
        $this->answer = function (Request $request) {
            $this->receive($request);

            return Http::failedConnection();
        };
        $this->send();
        $this->assertSame(['alchimie.stars 10' => false], $this->goalsOf($user));

        $this->answer = null;
        $this->progress($user, $this->stars, 1);
        $this->send();
        $this->assertSame([], $this->goalsOf($user));
        $this->assertSame(['alchimie.stars' => 1], $this->values[$user->etwin_id]);
    }

    public function test_a_banned_player_is_erased_then_sent_again_silently_once_unbanned(): void
    {
        [$user, $neverSent] = User::factory()->count(2)->create();
        $this->progress($user, $this->stars, 10);
        $neverSent->update(['banned_at' => now()]);
        $this->progress($neverSent, $this->stars, 10);
        $this->importPast();

        app(ModerationService::class)->ban($user, BanReason::CHEAT);
        $this->assertSame(ProgressResult::SENT, $this->send());
        $this->assertSame(['DELETE'], array_column($this->calls, 'method'));
        $this->assertSame([], $this->goalsOf($user));

        // nothing more, whatever happens
        $this->progress($user, $this->stars, 100);
        $this->assertSame(ProgressResult::UNCHANGED, $this->send());
        $this->assertSame(ProgressResult::UNCHANGED, $this->send(everyone: true));
        $this->assertCount(1, $this->calls);

        app(ModerationService::class)->unban($user);
        app(ModerationService::class)->unban($neverSent);
        $this->send();
        $this->assertSame(['alchimie.stars 10' => true, 'alchimie.stars 100' => true], $this->goalsOf($user));
        $this->assertSame(['alchimie.stars 10' => true], $this->goalsOf($neverSent));
    }

    public function test_an_eternaltwin_that_is_down_is_reported_once_then_caught_up(): void
    {
        Exceptions::fake();
        $users = User::factory()->count(101)->create();
        $this->importPast();
        $users->each(fn (User $user) => $this->progress($user, $this->stars, 10));

        foreach ([Http::failedConnection(), Http::response('Bad gateway', 502), Http::response('Bad gateway', 502)] as $failure) {
            $this->calls = [];
            $this->answer = fn () => $failure;
            $this->travel(5)->minutes();
            $this->artisan(SendEtwinProgress::class)->assertFailed();
            // stopped at once
            $this->assertCount(1, $this->calls);
        }
        Exceptions::assertReportedCount(1);
        $state = EtwinProgressState::current();
        $this->assertSame([ProgressResult::UNREACHABLE, 'HTTP 502'], [$state->result, $state->error]);
        $this->assertStringNotContainsString('the-secret', json_encode($state));

        $this->answer = null;
        $this->assertSame(ProgressResult::SENT, $this->send());
        // the levels of the outage are told
        $this->assertSame(['alchimie.stars 10' => false], $this->goalsOf($users->last()));
        $this->assertNull(EtwinProgressState::current()->error);
    }

    public function test_the_first_import_stays_silent_when_it_is_cut(): void
    {
        Exceptions::fake();
        $users = User::factory()->count(101)->create();
        $users->each(fn (User $user) => $this->progress($user, $this->stars, 10));
        $this->answer = fn () => count($this->calls) === 2 ? Http::failedConnection() : null;
        $this->assertSame(ProgressResult::UNREACHABLE, $this->send());

        $this->answer = null;
        $this->assertSame(ProgressResult::SENT, $this->send());
        $this->assertSame([100, 1, 1], array_map(fn (array $call) => count($call['data']['items']), $this->calls));
        $this->assertSame([true], array_values(array_unique(array_column(array_column($this->calls, 'data'), 'silent'))));
        $this->assertCount(101, $this->goals);
    }

    public function test_a_run_that_ends_during_the_call_is_sent_at_the_next_pass(): void
    {
        $user = User::factory()->create();
        $this->progress($user, $this->stars, 1);
        $this->importPast();

        $this->progress($user, $this->stars, 2);
        $this->answer = function () use ($user) {
            $this->progress($user, $this->stars, 10);

            return null;
        };
        $this->send();
        $this->assertSame(['alchimie.stars' => 2], $this->values[$user->etwin_id]);

        $this->answer = null;
        $this->send();
        $this->assertSame(['alchimie.stars 10' => false], $this->goalsOf($user));
    }

    public function test_a_level_lost_and_a_ban_while_the_sending_was_off_are_caught_up(): void
    {
        [$loser, $banned, $player] = User::factory()->count(3)->create();
        foreach ([$loser, $banned, $player] as $user) {
            $this->progress($user, $this->stars, 10);
        }
        $this->importPast();

        $this->setSettings(EternaltwinSettings::class, ['progress_enabled' => false]);
        $this->progress($loser, $this->stars, 1);
        $this->progress($player, $this->stars, 100);
        app(ModerationService::class)->ban($banned, BanReason::CHEAT);
        $this->send();
        $this->assertSame([], $this->calls);

        $this->travel(3)->days();
        $this->setSettings(EternaltwinSettings::class, ['progress_enabled' => true]);
        $this->assertSame(ProgressResult::SENT, $this->send());
        $this->assertSame([], $this->goalsOf($loser));
        $this->assertSame([], $this->goalsOf($banned));
        // three days of levels at once: the past
        $this->assertTrue($this->goalsOf($player)['alchimie.stars 100']);
    }

    public function test_the_past_of_new_achievements_is_silent_but_not_the_levels_of_the_others(): void
    {
        $user = User::factory()->create();
        $this->progress($user, $this->stars, 1);
        $site = $this->achievement('green_stars', null, [3]);
        $this->progress($user, $site, 7);
        $this->importPast();

        $this->publishCatalog();
        $this->progress($user, $this->stars, 10);
        $this->send();
        $this->assertSame(['alchimie.stars 10' => false, 'site.green_stars 3' => true], $this->goalsOf($user));
    }

    public function test_the_past_of_new_achievements_stays_silent_after_an_outage(): void
    {
        Exceptions::fake();
        [$user, $other] = User::factory()->count(2)->create();
        $this->progress($user, $this->stars, 1);
        $this->importPast();
        $site = $this->achievement('green_stars', null, [3]);
        $this->progress($user, $site, 7);
        $this->publishCatalog();

        $this->answer = fn () => Http::failedConnection();
        $this->send();
        $this->answer = null;
        $this->progress($other, $site, 3);
        $this->send();
        $this->assertSame(['site.green_stars 3' => true], $this->goalsOf($user));
        $this->assertSame(['site.green_stars 3' => true], $this->goalsOf($other));
    }

    // the levels of kado:achievements:fill-site
    public function test_the_levels_filled_from_the_past_are_silent(): void
    {
        $site = $this->achievement('green_stars', null, [3]);
        $this->publishCatalog();
        $user = User::factory()->create();
        $this->progress($user, $this->stars, 1);
        $this->importPast();

        app(ProgressSender::class)->importSiteAgain();
        $this->progress($user, $site, 3);
        $this->progress($user, $this->stars, 10);
        $this->send();
        $this->assertSame(['alchimie.stars 10' => false, 'site.green_stars 3' => true], $this->goalsOf($user));
    }

    public function test_closing_a_game_erases_nothing_until_a_level_is_lost(): void
    {
        $site = $this->achievement('green_stars', null, [3]);
        $this->publishCatalog();
        $user = User::factory()->create();
        $this->progress($user, $this->stars, 10);
        $this->progress($user, $site, 1);
        $this->importPast();

        $this->game->update(['is_active' => false]);
        $this->publishCatalog();
        $this->calls = [];
        $this->progress($user, $site, 2);
        $this->assertSame(ProgressResult::SENT, $this->send());
        $this->send(everyone: true);
        $this->assertNotContains('DELETE', array_column($this->calls, 'method'));
        $this->assertSame(['site.green_stars' => 2], $this->calls[0]['data']['items'][0]['stats']);

        // a run of the closed game found cheated
        $this->progress($user, $this->stars, 5);
        $this->send();
        $this->assertContains('DELETE', array_column($this->calls, 'method'));
        $this->assertSame([], $this->goalsOf($user));

        // open again: sent whole, silently
        $this->progress($user, $this->stars, 10);
        $this->send();
        $this->game->update(['is_active' => true]);
        $this->publishCatalog();
        $this->send();
        $this->assertSame(['alchimie.stars 10' => true], $this->goalsOf($user));
    }

    public function test_a_call_refused_does_not_block_the_others_nor_is_sent_at_each_pass(): void
    {
        $users = User::factory()->count(101)->create();
        $users->each(fn (User $user) => $this->progress($user, $this->stars, 10));
        $refused = $users->first();
        $this->answer = fn (Request $request) => str_contains($request->body(), $refused->etwin_id)
            ? Http::response(['error' => 'invalid stats', 'details' => ['user `x`: present twice']], 422)
            : null;

        $this->travel(1)->minutes();
        $this->artisan(SendEtwinProgress::class)->expectsOutputToContain('user `x`: present twice')->assertFailed();
        $this->assertCount(2, $this->calls);
        $this->assertCount(1, $this->goals);

        // left alone, but not forgotten by the admin
        $this->assertSame(ProgressResult::UNCHANGED, $this->send());
        $this->assertCount(2, $this->calls);
        $state = EtwinProgressState::current();
        $this->assertSame(['HTTP 422 : invalid stats', ['user `x`: present twice']], [$state->error, $state->details]);

        // a new catalogue: sent again, as silent as the first time
        $this->answer = null;
        $this->publishCatalog();
        $this->assertSame(ProgressResult::SENT, $this->send());
        $this->assertSame(['alchimie.stars 10' => true], $this->goalsOf($refused));
        $this->assertNull(EtwinProgressState::current()->error);
    }

    public function test_the_catalogue_changed_during_the_pass(): void
    {
        $user = User::factory()->create();
        $this->progress($user, $this->stars, 1);
        $this->importPast();

        $this->progress($user, $this->stars, 10);
        $this->progress($user, $this->bombs, 5);
        $this->answer = function () {
            $this->answer = null;
            $this->bombs->update(['is_active' => false]);
            $this->publishCatalog();

            return null;
        };
        $this->assertSame(ProgressResult::REFUSED, $this->send());
        $this->assertStringContainsString('alchimie.bombs', EtwinProgressState::current()->error);

        $this->assertSame(ProgressResult::SENT, $this->send());
        $this->assertSame(['alchimie.stars 10' => false], $this->goalsOf($user));
    }

    // (a wrong secret, a redirection, the page of another server...)
    public function test_an_answer_that_is_not_the_one_of_the_api_stops_the_pass(): void
    {
        $users = User::factory()->count(101)->create();
        $users->each(fn (User $user) => $this->progress($user, $this->stars, 10));

        foreach ([[403, ['error' => 'forbidden']], [301, ''], [200, '<html></html>']] as [$status, $body]) {
            $this->calls = [];
            $this->answer = fn () => Http::response($body, $status, ['Location' => 'http://elsewhere.test']);
            $this->assertSame(ProgressResult::REFUSED, $this->send());
            $this->assertCount(1, $this->calls);
            $this->assertStringStartsWith("HTTP {$status}", EtwinProgressState::current()->error);
        }

        $this->answer = null;
        $this->assertSame(ProgressResult::SENT, $this->send());
        $this->assertCount(101, $this->goals);
    }

    // a database copied to a site that speaks to another Eternaltwin
    public function test_another_eternaltwin_gets_everything(): void
    {
        $user = User::factory()->create();
        $this->progress($user, $this->stars, 10);
        $this->importPast();

        config(['services.etwin.eternaltwinUrl' => 'http://other.test']);
        $this->assertSame(ProgressResult::NO_CATALOG, $this->send());
        $this->publishCatalog();
        $this->values = [];
        $this->goals = [];
        $this->assertSame(ProgressResult::SENT, $this->send());
        $this->assertSame(['alchimie.stars 10' => true], $this->goalsOf($user));
    }

    public function test_two_passes_never_run_at_once(): void
    {
        $this->progress(User::factory()->create(), $this->stars, 10);
        $lock = app(ProgressSender::class)->lock();
        $this->assertTrue($lock->get());

        $this->assertSame(ProgressResult::BUSY, app(ProgressSender::class)->send());
        $this->assertSame([], $this->calls);

        $lock->release();
        $this->assertSame(ProgressResult::SENT, $this->send());
    }

    public function test_the_admin_turns_it_on_and_reads_the_last_sending(): void
    {
        $this->setSettings(EternaltwinSettings::class, ['progress_enabled' => false]);
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $this->get('/admin/manage-eternaltwin-settings')->assertOk()->assertSee('Progression des joueurs')->assertSee('Aucun envoi');
        $this->progress(User::factory()->create(), $this->stars, 10);

        Livewire::test(ManageEternaltwinSettings::class)->set('data.progress_enabled', true)->call('save')->assertHasNoErrors();
        $this->assertTrue(app(EternaltwinSettings::class)->refresh()->progress_enabled);

        $this->answer = fn () => Http::response(['error' => 'invalid stats', 'details' => ['user `x`: present twice']], 422);
        $this->send();
        Livewire::test(ManageEternaltwinSettings::class)
            ->assertSee(ProgressResult::REFUSED->getLabel())
            ->assertSee('0 à envoyer de nouveau, 0 à effacer, 1 refusé(s)')
            ->assertSee('HTTP 422 : invalid stats')
            ->assertSee('user `x`: present twice');

        $this->answer = null;
        $this->send(everyone: true);
        Livewire::test(ManageEternaltwinSettings::class)
            ->assertSee("1 joueur(s) envoyé(s), 0 inconnu(s) d'Eternaltwin, 0 effacé(s)")
            ->assertDontSee('invalid stats');
    }
}
