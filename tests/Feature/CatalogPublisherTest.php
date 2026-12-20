<?php

namespace Tests\Feature;

use App\Enums\AchievementCategory;
use App\Enums\CatalogResult;
use App\Filament\Pages\ManageEternaltwinSettings;
use App\Models\Achievement;
use App\Models\EtwinCatalogState;
use App\Models\Game;
use App\Models\User;
use App\Services\AchievementCatalog;
use App\Services\CatalogPublisher;
use App\Settings\EternaltwinSettings;
use App\Settings\SiteSettings;
use App\Support\AchievementTexts;
use Database\Seeders\AchievementsSeeder;
use Database\Seeders\GameSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

// the catalogue of the achievements sent to Eternaltwin, with the texts of tests/Fixtures/lang
class CatalogPublisherTest extends TestCase
{
    use RefreshDatabase;

    private const URL = 'http://etwin.test/api/v1/activity/catalog';

    private Game $game;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'app.url' => 'https://kado.test/',
            'services.etwin.eternaltwinUrl' => 'http://etwin.test/',
            'services.etwin.oauthId' => 'kadokadeo@clients',
            'services.etwin.oauthSecret' => 'the-secret',
        ]);
        $this->app->instance(AchievementTexts::class, new AchievementTexts(base_path('tests/Fixtures/lang')));
        $this->setSettings(EternaltwinSettings::class, ['catalog_enabled' => true]);
        $this->setSettings(SiteSettings::class, ['achievements_enabled' => true, 'i18n_enabled' => false]);

        $this->game = Game::factory()->create(['name' => 'Alchimie', 'is_active' => true]);
        $this->achievement('transformations', $this->game, [[5000, 200], [500, 40]]);
        $this->achievement('green_stars', null, [[20, 20_000]]);
    }

    /** @param  list<array{int, int}>  $levels  [target, reward] */
    private function achievement(string $key, ?Game $game, array $levels): Achievement
    {
        $achievement = Achievement::query()->create(['game_id' => $game?->id, 'key' => $key, 'category' => AchievementCategory::GLOBAL, 'progress_scope' => 'lifetime', 'is_active' => true]);
        foreach ($levels as [$target, $reward]) {
            $achievement->levels()->create(['level' => $target < 1000 ? 1 : 2, 'target' => $target, 'reward' => $reward]);
        }

        return $achievement;
    }

    private function publish(bool $evenUnchanged = false): CatalogResult
    {
        return app(CatalogPublisher::class)->publish($evenUnchanged);
    }

    /** @return list<array<string, mixed>> the stats sent last */
    private function sentStats(): array
    {
        return Http::recorded()->last()[0]['stats'];
    }

    private function accepts(): void
    {
        Http::fake([self::URL => Http::response('', 204)]);
    }

    public function test_the_catalogue_is_sent_with_the_secret_of_the_site(): void
    {
        $this->accepts();

        $this->assertSame(CatalogResult::PUBLISHED, $this->publish());

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request) => $request->method() === 'PUT' && $request->url() === self::URL
            && $request->hasHeader('Authorization', 'Basic '.base64_encode('kadokadeo@clients:the-secret')));
        $this->assertSame([
            [
                'key' => 'alchimie.transformations',
                // without its English name: only the languages that have the text
                'name' => ['fr-FR' => 'Alchimie : Transformations'],
                // (and without icons: the game has no images)
                'goals' => [
                    [
                        'score' => 500,
                        'points' => 40,
                        'title' => ['en-US' => 'Lab assistant', 'fr-FR' => 'Laborantin'],
                        'description' => ['en-US' => 'Make 500 transformations.', 'fr-FR' => 'Faire 500 transformations.'],
                    ],
                    [
                        'score' => 5000,
                        'points' => 200,
                        'title' => ['en-US' => 'Master Alchemist', 'fr-FR' => 'Maître Alchimiste'],
                        'description' => ['fr-FR' => 'Faire 5.000 transformations.'],
                    ],
                ],
            ],
            [
                'key' => 'site.green_stars',
                'name' => ['fr-FR' => 'Étoiles vertes'],
                'goals' => [[
                    'score' => 20,
                    // the most a goal can have
                    'points' => 10_000,
                    'title' => ['fr-FR' => 'Premières étoiles'],
                    'description' => ['fr-FR' => 'Avoir l\'étoile verte sur 20 jeux.'],
                    'icon' => 'https://kado.test/gfx/achievements/levels/site/green_stars-1.png',
                ]],
            ],
        ], $this->sentStats());

        $state = EtwinCatalogState::current();
        $this->assertSame([CatalogResult::PUBLISHED, 2, 3], [$state->result, $state->stats_count, $state->goals_count]);
        $this->assertSame(['alchimie.transformations', 'site.green_stars'], app(CatalogPublisher::class)->acceptedKeys());
    }

    // an achievement created in the admin: neither texts nor icons, only its name is never missing
    public function test_what_an_achievement_does_not_have_is_left_out(): void
    {
        $this->accepts();
        $this->achievement('unknown', $this->game, [[3, 0]]);
        $this->achievement('without_levels', null, []);

        $this->publish();

        $stats = collect($this->sentStats())->keyBy('key');
        $this->assertSame(['key' => 'alchimie.unknown', 'name' => ['fr-FR' => 'Alchimie : unknown'], 'goals' => [['score' => 3, 'points' => 0]]], $stats['alchimie.unknown']);
        $this->assertSame(['key' => 'site.without_levels', 'name' => ['fr-FR' => 'without_levels'], 'goals' => []], $stats['site.without_levels']);
        $this->assertStringContainsString('"goals":[]', Http::recorded()->last()[0]->body());
    }

    // Eternaltwin refuses an icon in http, except on the app itself (a local server)
    public function test_the_icons_are_in_https_or_on_a_local_server(): void
    {
        $this->accepts();
        config(['app.url' => 'http://kado.test']);
        $this->publish();
        $this->assertArrayNotHasKey('icon', $this->sentStats()[1]['goals'][0]);

        config(['app.url' => 'http://kadokadeo.localhost']);
        $this->publish();
        $this->assertSame('http://kadokadeo.localhost/gfx/achievements/levels/site/green_stars-1.png', $this->sentStats()[1]['goals'][0]['icon']);
    }

    public function test_the_same_catalogue_is_sent_once_whatever_the_language_of_the_process(): void
    {
        $this->accepts();
        $this->publish();
        app()->setLocale('en');
        $this->setSettings(SiteSettings::class, ['i18n_enabled' => true]);

        $this->assertSame(CatalogResult::UNCHANGED, $this->publish());
        Http::assertSentCount(1);
        $this->assertSame(CatalogResult::UNCHANGED, EtwinCatalogState::current()->result);

        $this->assertSame(CatalogResult::PUBLISHED, $this->publish(evenUnchanged: true));
        Http::assertSentCount(2);
    }

    public function test_a_change_of_the_admin_sends_the_catalogue_again(): void
    {
        $this->accepts();
        $this->publish();
        $level = $this->game->achievements()->sole()->levels()->where('level', 1)->sole();

        foreach ([['reward' => 50], ['target' => 600]] as $change) {
            $level->update($change);
            $this->assertSame(CatalogResult::PUBLISHED, $this->publish());
        }
        $this->assertSame([600, 50], [$this->sentStats()[0]['goals'][0]['score'], $this->sentStats()[0]['goals'][0]['points']]);

        $this->game->update(['is_active' => false]);
        $this->assertSame(CatalogResult::PUBLISHED, $this->publish());
        $this->assertSame(['site.green_stars'], array_column($this->sentStats(), 'key'));
        $this->assertSame(['site.green_stars'], app(CatalogPublisher::class)->acceptedKeys());

        $this->game->update(['is_active' => true]);
        $this->game->achievements()->sole()->update(['is_active' => false]);
        $this->assertSame(CatalogResult::UNCHANGED, $this->publish());
    }

    // a database copied to a site that speaks to another Eternaltwin
    public function test_what_another_eternaltwin_accepted_is_sent_again(): void
    {
        $this->accepts();
        $this->publish();
        config(['services.etwin.eternaltwinUrl' => 'http://other.test']);
        Http::fake(['http://other.test/*' => Http::response('', 204)]);

        $this->assertSame([], app(CatalogPublisher::class)->acceptedKeys());
        $this->assertSame(CatalogResult::PUBLISHED, $this->publish());
    }

    public function test_nothing_is_sent_when_the_publication_or_the_achievements_are_off_or_the_catalogue_empty(): void
    {
        Http::fake();
        $this->setSettings(EternaltwinSettings::class, ['catalog_enabled' => false]);
        $this->assertSame(CatalogResult::DISABLED, $this->publish(evenUnchanged: true));
        $this->assertNull(EtwinCatalogState::current()->result);

        $this->setSettings(EternaltwinSettings::class, ['catalog_enabled' => true]);
        $this->setSettings(SiteSettings::class, ['achievements_enabled' => false]);
        $this->assertSame(CatalogResult::ACHIEVEMENTS_DISABLED, $this->publish(evenUnchanged: true));
        $this->assertSame(CatalogResult::ACHIEVEMENTS_DISABLED, EtwinCatalogState::current()->result);

        $this->setSettings(SiteSettings::class, ['achievements_enabled' => true]);
        Achievement::query()->update(['is_active' => false]);
        $this->assertSame(CatalogResult::EMPTY, $this->publish(evenUnchanged: true));

        Http::assertNothingSent();
    }

    public function test_a_catalogue_over_a_limit_is_not_sent(): void
    {
        Http::fake();
        $row = ['game_id' => null, 'category' => 'global', 'progress_scope' => 'lifetime', 'is_active' => true];
        Achievement::query()->insert(array_map(fn (int $i) => ['key' => "many_{$i}"] + $row, range(1, AchievementCatalog::MAX_STATS - 1)));

        $this->assertSame(CatalogResult::TOO_LARGE, $this->publish());
        $this->assertSame(501, EtwinCatalogState::current()->stats_count);

        Achievement::query()->where('key', 'like', 'many_%')->delete();
        $levels = array_map(fn (int $i) => ['level' => $i, 'target' => $i, 'reward' => 0], range(1, AchievementCatalog::MAX_GOALS - 2));
        $this->achievement('many_levels', null, [])->levels()->createMany($levels);

        $this->assertSame(CatalogResult::TOO_LARGE, $this->publish());
        $this->assertSame(2001, EtwinCatalogState::current()->goals_count);
        Http::assertNothingSent();
    }

    public function test_a_refusal_is_kept_with_its_details_and_the_accepted_catalogue_stays(): void
    {
        $this->accepts();
        $this->publish();
        $this->achievement('refused', $this->game, [[1, 0]]);
        Http::swap(new Factory());
        Http::fake([self::URL => Http::response(['error' => 'Invalid catalog', 'details' => ['stat `a`: duplicate key', 'stat `b`: `name` has no text']], 422)]);

        $this->artisan('kado:etwin:publish-catalog')->expectsOutputToContain('stat `a`: duplicate key')->assertFailed();

        $state = EtwinCatalogState::current();
        $this->assertSame([CatalogResult::REFUSED, 'HTTP 422 : Invalid catalog', ['stat `a`: duplicate key', 'stat `b`: `name` has no text']], [$state->result, $state->error, $state->details]);
        $this->assertSame(['alchimie.transformations', 'site.green_stars'], app(CatalogPublisher::class)->acceptedKeys());

        // asked again at the next hour
        $this->assertSame(CatalogResult::REFUSED, $this->publish());
        Http::assertSentCount(2);
    }

    // (a redirection, the page of another server...)
    public function test_only_a_204_is_an_acceptance(): void
    {
        foreach ([[200, '<html></html>'], [301, ''], [403, ['error' => 'Forbidden']], [400, 'not json']] as [$status, $body]) {
            Http::swap(new Factory());
            Http::fake([self::URL => Http::response($body, $status, ['Location' => 'http://elsewhere.test'])]);

            $this->assertSame(CatalogResult::REFUSED, $this->publish());
            $this->assertStringStartsWith("HTTP {$status}", EtwinCatalogState::current()->error);
            Http::assertSentCount(1);
        }
        $this->assertSame([], app(CatalogPublisher::class)->acceptedKeys());
    }

    public function test_an_eternaltwin_that_is_down_is_reported_and_asked_again_later(): void
    {
        Exceptions::fake();
        foreach ([Http::failedConnection(), Http::response('Bad gateway', 502)] as $failure) {
            Http::swap(new Factory());
            Http::fake([self::URL => $failure]);
            $this->artisan('kado:etwin:publish-catalog')->assertFailed();
            $state = EtwinCatalogState::current();
            $this->assertSame(CatalogResult::UNREACHABLE, $state->result);
            $this->assertStringNotContainsString('the-secret', json_encode($state));
        }
        Exceptions::assertReportedCount(2);

        Http::swap(new Factory());
        $this->accepts();
        $this->artisan('kado:etwin:publish-catalog')->assertSuccessful();
        $this->assertNull(EtwinCatalogState::current()->error);
    }

    public function test_the_admin_publishes_and_reads_the_refusal(): void
    {
        $this->setSettings(EternaltwinSettings::class, ['catalog_enabled' => false]);
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $this->get('/admin/manage-eternaltwin-settings')->assertOk()->assertSee('Aucun envoi')->assertSee('2 sur 500');
        Http::fake([self::URL => Http::response(['error' => 'Invalid catalog', 'details' => ['stat `a`: duplicate key']], 422)]);

        $page = Livewire::test(ManageEternaltwinSettings::class)
            ->callAction('publish')
            ->assertNotified(CatalogResult::DISABLED->getLabel());
        Http::assertNothingSent();

        $page->set('data.catalog_enabled', true)->call('save')->assertHasNoErrors();
        $this->assertTrue(app(EternaltwinSettings::class)->refresh()->catalog_enabled);

        $page->callAction('publish')
            ->assertNotified(CatalogResult::REFUSED->getLabel())
            ->assertSee('stat `a`: duplicate key');
    }

    public function test_the_admin_is_warned_near_a_limit(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $row = ['game_id' => null, 'category' => 'global', 'progress_scope' => 'lifetime', 'is_active' => true];
        Achievement::query()->insert(array_map(fn (int $i) => ['key' => "many_{$i}"] + $row, range(1, 447)));
        Livewire::test(ManageEternaltwinSettings::class)->assertDontSee('La limite d\'Eternaltwin est proche');

        Achievement::query()->insert(['key' => 'one_more'] + $row);
        Livewire::test(ManageEternaltwinSettings::class)->assertSee('450 sur 500')->assertSee('La limite d\'Eternaltwin est proche');
    }

    // the checks of Eternaltwin (ActivityCatalog::validate) on the real achievements: a single mistake refuses the whole catalogue
    public function test_the_real_catalogue_is_valid(): void
    {
        $this->game->delete();
        Achievement::query()->delete();
        $this->seed([GameSeeder::class, AchievementsSeeder::class]);
        Game::query()->update(['is_active' => true]);
        $this->app->instance(AchievementTexts::class, new AchievementTexts(lang_path()));

        $stats = app(AchievementCatalog::class)->stats();

        $this->assertGreaterThan(100, count($stats));
        $this->assertSame(['stats' => count($stats), 'goals' => count(array_merge(...array_column($stats, 'goals')))], app(AchievementCatalog::class)->size());
        $this->assertSame(array_unique(array_column($stats, 'key')), array_column($stats, 'key'));
        foreach ($stats as $stat) {
            $this->assertMatchesRegularExpression('/^[A-Za-z0-9_.-]{1,64}$/', $stat['key']);
            $this->assertTexts($stat['name'], 100, $stat['key']);
            $scores = array_column($stat['goals'], 'score');
            $this->assertSame(array_unique($scores), $scores, $stat['key']);
            foreach ($stat['goals'] as $goal) {
                $at = "{$stat['key']} {$goal['score']}";
                $this->assertGreaterThanOrEqual(1, $goal['score'], $at);
                $this->assertTexts($goal['title'], 100, $at);
                $this->assertTexts($goal['description'], 500, $at);
            }
        }
        $bactery = collect($stats)->firstWhere('key', 'bactery.total_stars');
        $this->assertSame(['en-US' => 'Bactery: Stars gathered', 'fr-FR' => 'Bactery : Étoiles amassées'], $bactery['name']);
        $this->assertSame(['en-US' => 'Gather a total of 1,000 stars.', 'fr-FR' => 'Amasser un total de 1.000 étoiles.'], $bactery['goals'][2]['description']);
    }

    /** @param  array<string, string>  $texts */
    private function assertTexts(array $texts, int $max, string $at): void
    {
        $this->assertNotSame([], $texts, $at);
        foreach ($texts as $locale => $text) {
            $this->assertNotSame('', trim($text), "{$at} {$locale}");
            $this->assertLessThanOrEqual($max, mb_strlen($text), "{$at} {$locale}: {$text}");
        }
    }
}
