<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

// the progress of the players sent to Eternaltwin (App\Settings\EternaltwinSettings): nothing until an admin turns it on
return new class() extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('eternaltwin.progress_enabled', false);
    }

    public function down(): void
    {
        $this->migrator->delete('eternaltwin.progress_enabled');
    }
};
