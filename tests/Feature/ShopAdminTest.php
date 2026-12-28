<?php

namespace Tests\Feature;

use App\Filament\Pages\ManageSiteSettings;
use App\Filament\Pages\ManageSkinSettings;
use App\Filament\Pages\ManageThemeSettings;
use App\Models\User;
use App\Settings\SiteSettings;
use App\Settings\SkinSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

// « Paramètres > Boutique » of the admin: its tabs, « Thèmes » and « Skins de pseudo »
class ShopAdminTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create(['is_admin' => true]));
    }

    public function test_the_shop_is_in_the_settings_of_the_menu(): void
    {
        $this->get('/admin')->assertOk()
            ->assertSeeInOrder(['Paramètres', 'href="'.url('/admin/shop').'"', 'Boutique'], false)
            ->assertDontSee(url('/admin/shop/themes'))
            ->assertDontSee(url('/admin/shop/skins'));
    }

    public function test_the_tabs_in_their_order(): void
    {
        $this->get('/admin/shop')->assertRedirect('/admin/shop/themes');

        foreach (['/admin/shop/themes', '/admin/shop/skins'] as $page) {
            $this->get($page)->assertOk()
                ->assertSeeInOrder(['href="'.url('/admin/shop/themes').'"', 'Thèmes', 'href="'.url('/admin/shop/skins').'"', 'Skins de pseudo'], false);
        }
    }

    public function test_the_settings_of_the_site_no_longer_hold_the_prices_of_the_themes(): void
    {
        $this->setSettings(SiteSettings::class, ['theme_prices' => ['karbon' => 700]]);

        Livewire::test(ManageSiteSettings::class)
            ->assertFormFieldDoesNotExist('theme_prices.karbon')
            ->set('data.games_per_day', 25)
            ->call('save')
            ->assertHasNoErrors();

        $settings = app(SiteSettings::class)->refresh();
        $this->assertSame([25, 700], [$settings->games_per_day, $settings->themePrice('karbon')]);
    }

    public function test_the_admin_sets_the_prices_of_the_themes(): void
    {
        $this->setSettings(SiteSettings::class, ['games_per_day' => 25, 'theme_prices' => ['karbon' => 700]]);

        Livewire::test(ManageThemeSettings::class)
            ->assertSet('data.theme_prices.karbon', 700)
            // (free for everyone)
            ->assertFormFieldDoesNotExist('theme_prices.base')
            ->set('data.theme_prices.karbon', -1)
            ->call('save')
            ->assertHasErrors(['data.theme_prices.karbon'])
            ->set('data.theme_prices.karbon', 500)
            ->call('save')
            ->assertHasNoErrors();

        $settings = app(SiteSettings::class)->refresh();
        $this->assertSame(500, $settings->themePrice('karbon'));
        $this->assertSame(0, $settings->themePrice('base'));
        $this->assertSame(-1, $settings->themePrice('nope'));
        $this->assertSame(25, $settings->games_per_day);
    }

    public function test_the_admin_sets_the_sale_of_the_skins(): void
    {
        $this->get('/admin/shop/skins')->assertOk()->assertSee('Chouquette blindée');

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
        Livewire::test(ManageSkinSettings::class)
            ->set('data.prices.splash', -1)
            ->set('data.prices.mandapomme', null)
            ->call('save')
            ->assertHasErrors(['data.prices.splash', 'data.prices.mandapomme']);
    }

    public function test_the_page_of_the_skins_follows_the_catalogue(): void
    {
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
}
