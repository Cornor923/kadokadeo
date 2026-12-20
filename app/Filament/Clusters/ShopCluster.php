<?php

namespace App\Filament\Clusters;

use BackedEnum;
use Filament\Clusters\Cluster;
use Filament\Pages\Enums\SubNavigationPosition;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

// what the players buy with their Kado points to change looks, a tab by page ($cluster of the pages): the themes of the
// site and the skins of the names
class ShopCluster extends Cluster
{
    protected static ?string $title = 'Boutique';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShoppingBag;

    protected static string|UnitEnum|null $navigationGroup = 'Paramètres';

    protected static ?SubNavigationPosition $subNavigationPosition = SubNavigationPosition::Top;
}
