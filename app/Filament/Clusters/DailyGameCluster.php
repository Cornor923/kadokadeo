<?php

namespace App\Filament\Clusters;

use BackedEnum;
use Filament\Clusters\Cluster;
use Filament\Pages\Enums\SubNavigationPosition;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

// the settings of the daily game, a tab by page ($cluster of the pages): its ranking and its contracts
class DailyGameCluster extends Cluster
{
    protected static ?string $title = 'Jeu du jour';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static string|UnitEnum|null $navigationGroup = 'Paramètres';

    protected static ?SubNavigationPosition $subNavigationPosition = SubNavigationPosition::Top;
}
