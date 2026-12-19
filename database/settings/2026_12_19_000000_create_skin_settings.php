<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

// the skins of the names (App\Settings\SkinSettings): off until they open; the ones not for sale are given by the
// achievements or by an admin
return new class() extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('skins.enabled', false);
        $this->migrator->add('skins.prices', [
            'piou-frais' => 2000,
            'splash' => 2000,
            'mandapomme' => 2000,
            'lave' => 5000,
            'medusa' => 8000,
            'galaxie' => 15000,
            'encre' => 0,
            'chouquette' => 0,
            'arc-en-ciel' => 0,
            'tubulo' => 0,
            'premium' => 0,
        ]);
        $this->migrator->add('skins.for_sale', [
            'piou-frais' => true,
            'splash' => true,
            'mandapomme' => true,
            'lave' => true,
            'medusa' => true,
            'galaxie' => true,
            'encre' => false,
            'chouquette' => false,
            'arc-en-ciel' => false,
            'tubulo' => false,
            'premium' => false,
        ]);
    }

    public function down(): void
    {
        $this->migrator->delete('skins.enabled');
        $this->migrator->delete('skins.prices');
        $this->migrator->delete('skins.for_sale');
    }
};
