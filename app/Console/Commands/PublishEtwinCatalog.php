<?php

namespace App\Console\Commands;

use App\Models\EtwinCatalogState;
use App\Services\CatalogPublisher;
use Illuminate\Console\Command;

// the catalogue of the achievements, sent to Eternaltwin when it changed (App\Services\CatalogPublisher)
class PublishEtwinCatalog extends Command
{
    protected $signature = 'kado:etwin:publish-catalog {--force : send it even when Eternaltwin already has it}';

    protected $description = 'Publish the catalogue of the achievements to Eternaltwin when it changed';

    public function handle(CatalogPublisher $publisher): int
    {
        $result = $publisher->publish(evenUnchanged: (bool) $this->option('force'));
        if (!$result->isFailure()) {
            $this->info("Catalogue of the achievements: {$result->value}");

            return self::SUCCESS;
        }

        $state = EtwinCatalogState::current();
        $this->error("Catalogue of the achievements: {$result->value} ({$state->stats_count} stats, {$state->goals_count} goals) {$state->error}");
        foreach ($state->details ?? [] as $detail) {
            $this->line("- {$detail}");
        }

        return self::FAILURE;
    }
}
