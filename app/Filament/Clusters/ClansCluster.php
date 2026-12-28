<?php

namespace App\Filament\Clusters;

use BackedEnum;
use Filament\Clusters\Cluster;
use Filament\Pages\Enums\SubNavigationPosition;
use Filament\Support\Icons\Heroicon;

// everything about the clans, a tab by page ($cluster of the pages and resources): their settings and their list
class ClansCluster extends Cluster
{
    protected static ?string $title = 'Clans';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    // (after « Jeux » and « Utilisateurs », above « Succès »)
    protected static ?int $navigationSort = 1;

    protected static ?SubNavigationPosition $subNavigationPosition = SubNavigationPosition::Top;
}
