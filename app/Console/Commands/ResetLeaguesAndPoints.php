<?php

namespace App\Console\Commands;

use App\Models\Period;
use App\Services\KadoLedger;
use App\Services\LeagueService;
use App\Services\PeriodClosure;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

// « Réinitialiser ligues et points Kado » (admin dashboard, MaintenanceActions): everybody starts again from the
// beginner league and 0 Kado points, in the middle of a period (the launch of the clans). The leagues and the promotions
// of the past periods are deleted, the Kado points history too. Refused during a close and while one is not complete:
// a reward given after the reset would be paid again (KadoLedger::wipe forgets what was paid). Run again, it changes
// nothing more.
class ResetLeaguesAndPoints extends Command
{
    protected $signature = 'kado:reset-leagues-and-points';

    protected $description = 'Puts every player back in the beginner league and their Kado points to 0, history deleted.';

    public function handle(LeagueService $leagues, KadoLedger $ledger, PeriodClosure $closure): int
    {
        $lock = $closure->lock();
        if (!$lock->get()) {
            $this->error('A close is running.');

            return self::FAILURE;
        }

        try {
            $unfinished = $closure->unfinished();
            if ($unfinished->isNotEmpty()) {
                $this->error('The close of period '.$unfinished->first()->id.' is not complete (kado:prepare-new-period).');

                return self::FAILURE;
            }
            $period = Period::current()->first();
            if (!$period) {
                $this->error('No period is open: the last one is waiting for its close (kado:prepare-new-period).');

                return self::FAILURE;
            }

            DB::transaction(function () use ($leagues, $ledger, $period) {
                $leagues->resetToBeginner($period);
                $ledger->wipe();
            });
            $this->info('Leagues and Kado points reset in period '.$period->id.'.');

            return self::SUCCESS;
        } finally {
            $lock->release();
        }
    }
}
