<?php

namespace App\Filament\Resources\SiteAchievements;

use App\Filament\Clusters\AchievementsCluster;
use App\Filament\Resources\SiteAchievements\Pages\ManageSiteAchievements;
use App\Models\Achievement;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;

// the achievements without a game (the ones of the games: GameAchievementResource)
class SiteAchievementResource extends Resource
{
    protected static ?string $model = Achievement::class;

    protected static ?string $cluster = AchievementsCluster::class;

    protected static ?int $navigationSort = 4;

    protected static ?string $slug = 'site';

    protected static ?string $modelLabel = 'succès du site';

    protected static ?string $pluralModelLabel = 'succès du site';

    protected static ?string $navigationLabel = 'Succès du site';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedStar;

    /** @return Builder<Achievement> */
    public static function getEloquentQuery(): Builder
    {
        return Achievement::query()->whereNull('game_id')->with('levels');
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageSiteAchievements::route('/'),
        ];
    }
}
