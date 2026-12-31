<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

// the skins of Binary, Cosmo Crash, Phagocytoz and K-Slash, for sale (App\Settings\SkinSettings)
return new class() extends SettingsMigration
{
    private const PRICES = ['binary' => 5000, 'cosmocrash' => 8000, 'phagocytoz' => 8000, 'kslash' => 8000];

    public function up(): void
    {
        // (what an admin already saved for them is kept)
        $this->migrator->update('skins.prices', fn ($prices) => [...self::PRICES, ...(array) $prices]);
        $this->migrator->update('skins.for_sale', fn ($sales) => [...array_fill_keys(array_keys(self::PRICES), true), ...(array) $sales]);
    }

    public function down(): void
    {
        $this->migrator->update('skins.prices', fn ($prices) => array_diff_key((array) $prices, self::PRICES));
        $this->migrator->update('skins.for_sale', fn ($sales) => array_diff_key((array) $sales, self::PRICES));
    }
};
