<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

// what the site sends to Eternaltwin (App\Settings\EternaltwinSettings): nothing until an admin turns it on
return new class() extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('eternaltwin.catalog_enabled', false);
    }

    public function down(): void
    {
        $this->migrator->delete('eternaltwin.catalog_enabled');
    }
};
