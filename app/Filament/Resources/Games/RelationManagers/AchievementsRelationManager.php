<?php

namespace App\Filament\Resources\Games\RelationManagers;

use App\Filament\Concerns\ManagesAchievements;
use Filament\Resources\RelationManagers\RelationManager;

class AchievementsRelationManager extends RelationManager
{
    use ManagesAchievements;

    protected static string $relationship = 'achievements';

    protected static ?string $title = 'Succès';

    protected static ?string $modelLabel = 'succès';

    protected static ?string $pluralModelLabel = 'succès';
}
