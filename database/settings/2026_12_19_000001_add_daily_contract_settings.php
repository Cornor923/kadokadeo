<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class() extends SettingsMigration
{
    public function up(): void
    {
        // the contract of the daily game: how rare the hard ones are, and what they pay (App\Services\DailyContract)
        $this->migrator->add('site.daily_contract_lambda', 2.0);
        $this->migrator->add('site.daily_contract_kado_exponent', 2.2);
        $this->migrator->add('site.daily_contract_kado_min', 1);
        $this->migrator->add('site.daily_contract_kado_max', 500);
    }

    public function down(): void
    {
        $this->migrator->delete('site.daily_contract_lambda');
        $this->migrator->delete('site.daily_contract_kado_exponent');
        $this->migrator->delete('site.daily_contract_kado_min');
        $this->migrator->delete('site.daily_contract_kado_max');
    }
};
