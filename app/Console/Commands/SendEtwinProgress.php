<?php

namespace App\Console\Commands;

use App\Models\EtwinProgressState;
use App\Services\ProgressSender;
use Illuminate\Console\Command;

// the progress of the players in the achievements, sent to Eternaltwin when it changed (App\Services\ProgressSender)
class SendEtwinProgress extends Command
{
    protected $signature = 'kado:etwin:send-progress {--all : send every player again, silently, to repair what was missed}';

    protected $description = 'Send the progress of the players that changed to Eternaltwin';

    public function handle(ProgressSender $sender): int
    {
        $result = $sender->send(everyone: (bool) $this->option('all'));
        if (!$result->isFailure()) {
            $this->info("Progress of the players: {$result->value}");

            return self::SUCCESS;
        }

        $state = EtwinProgressState::current();
        $this->error("Progress of the players: {$result->value} {$state->error}");
        foreach ($state->details ?? [] as $detail) {
            $this->line("- {$detail}");
        }

        return self::FAILURE;
    }
}
