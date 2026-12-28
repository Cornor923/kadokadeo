<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class() extends SettingsMigration
{
    public function up(): void
    {
        // kado points of a star of each colour won in a period, paid when the run that wins it ends (App\Services\RunOutcome)
        $this->migrator->add('site.star_reward_green', 1);
        $this->migrator->add('site.star_reward_orange', 2);
        $this->migrator->add('site.star_reward_red', 4);
        $this->migrator->add('site.star_reward_purple', 8);
    }

    public function down(): void
    {
        $this->migrator->delete('site.star_reward_green');
        $this->migrator->delete('site.star_reward_orange');
        $this->migrator->delete('site.star_reward_red');
        $this->migrator->delete('site.star_reward_purple');
    }
};
