<?php

namespace App\Filament\Resources\GameAchievements;

use App\Filament\Clusters\AchievementsCluster;
use App\Filament\Resources\GameAchievements\Pages\ManageGameAchievements;
use App\Models\Achievement;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;

// the achievements of every game; the tab « Succès » of a game has its own ones
class GameAchievementResource extends Resource
{
    protected static ?string $model = Achievement::class;

    protected static ?string $cluster = AchievementsCluster::class;

    protected static ?int $navigationSort = 3;

    protected static ?string $slug = 'games';

    protected static ?string $modelLabel = 'succès d\'un jeu';

    protected static ?string $pluralModelLabel = 'succès des jeux';

    protected static ?string $navigationLabel = 'Succès des jeux';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPuzzlePiece;

    /** @return Builder<Achievement> */
    public static function getEloquentQuery(): Builder
    {
        return Achievement::query()->whereNotNull('game_id')->with(['game', 'levels']);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageGameAchievements::route('/'),
        ];
    }
}
