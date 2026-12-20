<?php

namespace App\Filament\Resources\GameAchievements\Pages;

use App\Filament\Concerns\ManagesAchievements;
use App\Filament\Resources\GameAchievements\GameAchievementResource;
use Filament\Forms\Components\Select;
use Filament\Resources\Pages\ManageRecords;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class ManageGameAchievements extends ManageRecords
{
    use ManagesAchievements {
        form as achievementForm;
        table as achievementTable;
    }

    protected static string $resource = GameAchievementResource::class;

    protected static ?string $title = 'Succès des jeux';

    public function form(Schema $schema): Schema
    {
        $schema = $this->achievementForm($schema);

        return $schema->components([
            // (the progress of the players and the key published to Eternaltwin follow the game)
            Select::make('game_id')
                ->label('Jeu')
                ->relationship('game', 'name')
                ->searchable()
                ->preload()
                ->required()
                ->disabledOn('edit')
                ->columnSpanFull(),
            ...$schema->getComponents(withHidden: true),
        ]);
    }

    public function table(Table $table): Table
    {
        $table = $this->achievementTable($table);

        return $table
            ->columns([
                TextColumn::make('game.name')
                    ->label('Jeu')
                    ->searchable()
                    ->sortable(),
                ...array_values($table->getColumns()),
            ])
            ->pushFilters([
                SelectFilter::make('game')
                    ->label('Jeu')
                    ->relationship('game', 'name')
                    ->searchable()
                    ->preload(),
            ])
            ->defaultSort('game.name');
    }
}
