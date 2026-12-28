<?php

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

// the sale of the skins of the names (config kado.skins, App\Services\SkinService)
class SkinSettings extends Settings
{
    // off: the players neither see, buy nor choose a skin (window.Kado.skins_enabled); the admins and the achievements
    // give them anyway, without a notification
    public bool $enabled;

    // the price in Kado points of the skins: [key => price], the one of the catalogue when a skin has none
    public array $prices;

    // the skins the players can buy: [key => bool], not for sale when missing (a skin added to the catalogue later)
    public array $for_sale;

    public static function group(): string
    {
        return 'skins';
    }

    // the price of a skin of the catalogue, -1 when there is no such skin
    public function price(string $skin): int
    {
        $default = config('kado.skins')[$skin]['price'] ?? null;

        return $default === null ? -1 : max(0, (int) ($this->prices[$skin] ?? $default));
    }

    public function isForSale(string $skin): bool
    {
        return isset(config('kado.skins')[$skin]) && (bool) ($this->for_sale[$skin] ?? false);
    }
}
