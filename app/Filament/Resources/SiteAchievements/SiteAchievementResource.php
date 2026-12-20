<?php

namespace App\Filament\Resources\SiteAchievements;

use App\Filament\Resources\SiteAchievements\Pages\ManageSiteAchievements;
use App\Models\Achievement;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;

// the achievements without a game; the ones of a game are on its page
class SiteAchievementResource extends Resource
{
    protected static ?string $model = Achievement::class;

    protected static ?string $slug = 'site-achievements';

    protected static ?string $modelLabel = 'succès du site';

    protected static ?string $pluralModelLabel = 'succès du site';

    protected static ?string $navigationLabel = 'Succès du site';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTrophy;

    /** @return Builder<Achievement> */
    public static function getEloquentQuery(): Builder
    {
        return Achievement::query()->whereNull('game_id');
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageSiteAchievements::route('/'),
        ];
    }
}
