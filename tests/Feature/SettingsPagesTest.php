<?php

namespace Tests\Feature;

use App\Enums\AntiCheatBit;
use App\Filament\Pages\ManageAchievementSettings;
use App\Filament\Pages\ManageAntiCheatSettings;
use App\Filament\Pages\ManageReplaySettings;
use App\Filament\Pages\ManageSiteSettings;
use App\Filament\Pages\ManageSkinSettings;
use App\Models\Game;
use App\Models\User;
use App\Settings\AntiCheatSettings;
use App\Settings\ReplaySettings;
use App\Settings\SiteSettings;
use App\Settings\SkinSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

// the settings that were in the env until 2026-10 (config/kado.php), now in the admin panel
class SettingsPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_thresholds_of_an_analyzer_are_typed(): void
    {
        $this->setSettings(AntiCheatSettings::class, ['analysis_games' => [
            ['game' => 'binary', 'params' => ['min_decisions' => '30', 'optimal_rate' => '0.8', 'strict' => 'true', 'off' => 'false', 'mode' => 'fast', '' => '1']],
        ]]);
        $settings = app(AntiCheatSettings::class);

        $this->assertSame(['min_decisions' => 30, 'optimal_rate' => 0.8, 'strict' => true, 'off' => false, 'mode' => 'fast'], $settings->analysisConfig('binary'));
        // no thresholds: the defaults of the analyzer
        $this->assertSame([], $settings->analysisConfig('kaskade2'));
    }

    public function test_the_analyzers_are_the_files_of_the_games(): void
    {
        $keys = AntiCheatSettings::analyzerKeys();

        $this->assertContains('binary', $keys);
        $this->assertContains('kaskade2', $keys);
        $this->assertNotContains('binary.test', $keys);
    }

    public function test_the_admin_sets_the_anti_cheat(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        Game::factory()->create(['name' => 'Binary']);

        Livewire::test(ManageAntiCheatSettings::class)
            // the masks as their checked boxes
            ->assertSet('data.ignored_bits', ['64', '128'])
            ->set('data.soft_bits', [(string) AntiCheatBit::FOREIGN_DISPLAY_OBJECT->value, (string) AntiCheatBit::CODE_PATCHED->value])
            ->set('data.require_rng_stir', true)
            ->set('data.verifier_untrusted_games', ['binary'])
            ->set('data.analysis_games', [
                ['game' => 'binary', 'params' => ['min_decisions' => '40']],
            ])
            ->call('save')
            ->assertHasNoErrors();

        $settings = app(AntiCheatSettings::class)->refresh();
        $this->assertSame(0x12, $settings->soft_bits);
        $this->assertSame(0xC0, $settings->ignored_bits);
        $this->assertTrue($settings->require_rng_stir);
        $this->assertTrue($settings->isUntrustedGame('binary'));
        $this->assertSame(['min_decisions' => 40], $settings->analysisConfig('binary'));
        $this->assertSame([], $settings->analysisConfig('kaskade2'));
    }

    public function test_the_thresholds_are_kept_when_the_page_is_saved(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));

        Livewire::test(ManageAntiCheatSettings::class)->call('save')->assertHasNoErrors();

        $settings = app(AntiCheatSettings::class)->refresh();
        $this->assertSame(['min_decisions' => 25, 'optimal_rate' => 0.85, 'max_depth' => 3], $settings->analysisConfig('binary'));
        $this->assertSame(['min_decisions' => 15, 'optimal_rate' => 0.9, 'max_depth' => 3], $settings->analysisConfig('kaskade2'));
        $this->assertSame(0x3F0, $settings->soft_bits);
    }

    public function test_an_analyzer_has_one_row_only(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));

        Livewire::test(ManageAntiCheatSettings::class)
            ->set('data.analysis_games', [
                ['game' => 'binary', 'params' => []],
                ['game' => 'binary', 'params' => []],
            ])
            ->call('save')
            ->assertHasErrors();
    }

    public function test_the_admin_writes_the_announcement_in_every_language_of_the_site(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));

        Livewire::test(ManageSiteSettings::class)
            ->assertFormFieldExists('announcement_contents.fr')
            ->assertFormFieldExists('announcement_contents.en')
            ->set('data.announcement_contents.fr', 'Bonjour')
            ->set('data.announcement_contents.en', 'Hello')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(['fr' => 'Bonjour', 'en' => 'Hello'], app(SiteSettings::class)->refresh()->announcement_contents);
    }

    public function test_the_admin_sets_the_games_of_the_site(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));

        Livewire::test(ManageSiteSettings::class)
            ->set('data.games_per_day', 25)
            ->set('data.daily_ranking_kado_per_point', 7)
            ->set('data.star_reward_red', 5)
            ->set('data.theme_prices.karbon', 500)
            ->call('save')
            ->assertHasNoErrors();

        $settings = app(SiteSettings::class)->refresh();
        $this->assertSame(25, $settings->games_per_day);
        $this->assertSame(7, $settings->daily_ranking_kado_per_point);
        $this->assertSame(5, $settings->star_reward_red);
        $this->assertSame(500, $settings->themePrice('karbon'));
        $this->assertSame(0, $settings->themePrice('base'));
        $this->assertSame(-1, $settings->themePrice('nope'));
    }

    public function test_the_achievements_are_turned_on_in_their_own_page(): void
    {
        $this->setSettings(SiteSettings::class, ['achievements_enabled' => false, 'games_per_day' => 25]);
        $this->actingAs(User::factory()->create(['is_admin' => true]));

        Livewire::test(ManageAchievementSettings::class)->set('data.achievements_enabled', true)->call('save')->assertHasNoErrors();

        $settings = app(SiteSettings::class)->refresh();
        $this->assertTrue($settings->achievements_enabled);
        $this->assertSame(25, $settings->games_per_day);
    }

    public function test_the_admin_sets_the_contract_of_the_daily_game(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        Game::factory()->create(['name' => 'Interwheel', 'stars' => [16847, 28881, 34898], 'score_rankv1' => 58000]);
        $this->get('/admin/manage-site-settings')->assertOk()->assertSee('Contrat du jour')->assertSee('Interwheel');

        Livewire::test(ManageSiteSettings::class)
            ->assertSet('data.daily_contract_lambda', 2)
            ->assertSet('data.daily_contract_kado_exponent', 2.2)
            ->assertSet('data.daily_contract_kado_min', 1)
            ->assertSet('data.daily_contract_kado_max', 500)
            ->set('data.daily_contract_lambda', '1.5')
            ->set('data.daily_contract_kado_exponent', '3')
            ->set('data.daily_contract_kado_min', '9')
            ->set('data.daily_contract_kado_max', '1000')
            ->call('save')
            ->assertHasNoErrors();

        $settings = app(SiteSettings::class)->refresh();
        $this->assertSame(1.5, $settings->daily_contract_lambda);
        $this->assertSame(3.0, $settings->daily_contract_kado_exponent);
        $this->assertSame([9, 1000], [$settings->daily_contract_kado_min, $settings->daily_contract_kado_max]);
    }

    public function test_the_contract_of_the_daily_game_refuses_what_gives_no_curve(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));

        Livewire::test(ManageSiteSettings::class)
            ->set('data.daily_contract_lambda', 0)
            ->set('data.daily_contract_kado_exponent', -1)
            ->set('data.daily_contract_kado_min', 0)
            ->set('data.daily_contract_kado_max', 1.5)
            ->call('save')
            ->assertHasErrors(['data.daily_contract_lambda', 'data.daily_contract_kado_exponent', 'data.daily_contract_kado_min', 'data.daily_contract_kado_max']);

        // the maximum below the minimum
        Livewire::test(ManageSiteSettings::class)
            ->set('data.daily_contract_kado_min', '10')
            ->set('data.daily_contract_kado_max', '9')
            ->call('save')
            ->assertHasErrors(['data.daily_contract_kado_max']);
    }

    public function test_the_admin_sets_the_sale_of_the_skins(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $this->get('/admin/manage-skin-settings')->assertOk()->assertSee('Chouquette blindée');

        Livewire::test(ManageSkinSettings::class)
            ->set('data.enabled', true)
            ->set('data.prices.piou-frais', 2500)
            ->set('data.for_sale.piou-frais', false)
            ->set('data.prices.arc-en-ciel', 9000)
            ->set('data.for_sale.arc-en-ciel', true)
            ->call('save')
            ->assertHasNoErrors();

        $settings = app(SkinSettings::class)->refresh();
        $this->assertTrue($settings->enabled);
        $this->assertSame([2500, false], [$settings->price('piou-frais'), $settings->isForSale('piou-frais')]);
        $this->assertSame([9000, true], [$settings->price('arc-en-ciel'), $settings->isForSale('arc-en-ciel')]);
        // the others are left as they were
        $this->assertSame([2000, true], [$settings->price('splash'), $settings->isForSale('splash')]);
        $this->assertSame([0, false], [$settings->price('premium'), $settings->isForSale('premium')]);
    }

    public function test_the_price_of_a_skin_is_a_positive_integer(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));

        Livewire::test(ManageSkinSettings::class)
            ->set('data.prices.splash', -1)
            ->set('data.prices.mandapomme', null)
            ->call('save')
            ->assertHasErrors(['data.prices.splash', 'data.prices.mandapomme']);
    }

    public function test_the_page_of_the_skins_follows_the_catalogue(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        config(['kado.skins' => ['later' => ['price' => 1234]]]);

        // a skin added later starts with its default price, not for sale
        Livewire::test(ManageSkinSettings::class)
            ->assertSet('data.prices.later', 1234)
            ->assertSet('data.for_sale.later', false)
            ->call('save')
            ->assertHasNoErrors();

        // and the ones withdrawn keep their price, for the day they come back
        $settings = app(SkinSettings::class)->refresh();
        $this->assertSame([1234, 15000], [$settings->prices['later'], $settings->prices['galaxie']]);
        $this->assertSame([false, true], [$settings->for_sale['later'], $settings->for_sale['galaxie']]);
    }

    public function test_a_replay_stays_under_the_limit_of_php(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));

        Livewire::test(ManageReplaySettings::class)
            ->set('data.max_length', 20_000_000)
            ->call('save')
            ->assertHasErrors(['data.max_length']);

        Livewire::test(ManageReplaySettings::class)
            ->set('data.max_length', 5_000_000)
            ->call('save')
            ->assertHasNoErrors();
        $this->assertSame(5_000_000, app(ReplaySettings::class)->refresh()->max_length);
    }
}
