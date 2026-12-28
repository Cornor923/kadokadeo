<?php

namespace App\Console\Commands;

use App\Services\PlayRights;
use Illuminate\Console\Command;

class ResetDailyGames extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'kado:reset-daily-games';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Reset daily games for all users';

    public function handle(PlayRights $playRights): void
    {
        $playRights->grantDaily();

        $this->info('Daily games have been reset successfully.');
    }
}
