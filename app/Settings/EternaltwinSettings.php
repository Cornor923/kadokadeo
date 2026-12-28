<?php

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

// what the site sends to Eternaltwin (https://eternaltwin.org/docs/app/etwin-activity)
class EternaltwinSettings extends Settings
{
    // the catalogue of the achievements (App\Services\CatalogPublisher), sent every hour when it changed. Off: nothing is sent,
    // Eternaltwin keeps the last one
    public bool $catalog_enabled;

    // the progress of the players (App\Services\ProgressSender), sent every minute when it changed. Off: nothing is sent nor
    // erased, Eternaltwin keeps what it has
    public bool $progress_enabled;

    public static function group(): string
    {
        return 'eternaltwin';
    }
}
