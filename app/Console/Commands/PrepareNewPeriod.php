<?php

namespace App\Console\Commands;

use App\Models\Period;
use App\Services\PeriodClosure;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

// every hour (routes/console.php): the rewards of a close that stopped before its end given again, and the last
// period closed once it is over, the next one opened from the Monday of the week (App\Services\PeriodClosure)
class PrepareNewPeriod extends Command
{
    protected $signature = 'kado:prepare-new-period';

    protected $description = 'Closes the current period once it is over and opens a new one.';

    public function handle(PeriodClosure $closure): int
    {
        // (the schedule runs one at a time, this lock also stops one run by hand meanwhile: a reward paid twice)
        $lock = Cache::lock('kado:prepare-new-period', 7200);
        if (!$lock->get()) {
            $this->info('Another close is running.');

            return self::SUCCESS;
        }

        try {
            return $this->prepare($closure);
        } finally {
            $lock->release();
        }
    }

    private function prepare(PeriodClosure $closure): int
    {
        $complete = $closure->resume();

        $period = Period::query()->orderByDesc('id')->first();
        if ($period && !$period->isOver()) {
            $this->info('Current period is still active, no new period created.');

            return $complete ? self::SUCCESS : self::FAILURE;
        }
        if (!$period) {
            $this->info('No period found to close.');
        }

        [$next, $rewarded] = $closure->close($period, ...Period::boundsFrom(now(), $period));
        $this->info('Period '.$next->id.' created: '.$next->start_at->toDateString().' to '.$next->end_at->toDateString());

        return $complete && $rewarded ? self::SUCCESS : self::FAILURE;
    }
}
