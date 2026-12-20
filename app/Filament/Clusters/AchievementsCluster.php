<?php

namespace App\Filament\Clusters;

use BackedEnum;
use Filament\Clusters\Cluster;
use Filament\Pages\Enums\SubNavigationPosition;
use Filament\Support\Icons\Heroicon;

// everything about the achievements, a tab by page ($cluster of the pages and resources): their settings, what is sent to
// Eternaltwin, the ones of the games and the ones of the site
class AchievementsCluster extends Cluster
{
    protected static ?string $title = 'Succès';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTrophy;

    // (after « Jeux » and « Utilisateurs »)
    protected static ?int $navigationSort = 1;

    protected static ?SubNavigationPosition $subNavigationPosition = SubNavigationPosition::Top;
}
