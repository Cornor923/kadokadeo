<?php

namespace Tests\Feature;

use App\Settings\SkinSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// the sale of the skins of the names (App\Settings\SkinSettings) and their catalogue (config kado.skins)
class SkinSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_skins_are_off_by_default(): void
    {
        $this->assertFalse(app(SkinSettings::class)->enabled);
    }

    public function test_the_page_tells_the_front_whether_the_skins_are_on(): void
    {
        $this->get('/games')->assertOk()->assertSee('skins_enabled: false', false);

        $this->setSettings(SkinSettings::class, ['enabled' => true]);
        $this->get('/games')->assertOk()->assertSee('skins_enabled: true', false);
    }

    public function test_the_first_prices_and_sales(): void
    {
        $settings = app(SkinSettings::class);

        $this->assertSame([
            'piou-frais' => [2000, true],
            'splash' => [2000, true],
            'mandapomme' => [2000, true],
            'lave' => [5000, true],
            'binary' => [5000, true],
            'medusa' => [8000, true],
            'cosmocrash' => [8000, true],
            'phagocytoz' => [8000, true],
            'kslash' => [8000, true],
            'galaxie' => [15000, true],
            'encre' => [0, false],
            'chouquette' => [0, false],
            'arc-en-ciel' => [0, false],
            'tubulo' => [0, false],
            'premium' => [0, false],
        ], collect(config('kado.skins'))->map(fn (array $skin, string $key) => [$settings->price($key), $settings->isForSale($key)])->all());
    }

    public function test_a_skin_added_later_has_its_default_price_and_is_not_for_sale(): void
    {
        config(['kado.skins.later' => ['price' => 1234]]);
        $settings = app(SkinSettings::class);

        $this->assertSame([1234, false], [$settings->price('later'), $settings->isForSale('later')]);
        $this->setSettings(SkinSettings::class, ['prices' => ['later' => 10], 'for_sale' => ['later' => true]]);
        $this->assertSame([10, true], [$settings->price('later'), $settings->isForSale('later')]);
    }
}
