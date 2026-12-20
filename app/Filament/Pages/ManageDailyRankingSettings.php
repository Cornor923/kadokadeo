<?php

namespace App\Filament\Pages;

use App\Filament\Clusters\DailyGameCluster;
use App\Filament\Resources\Users\UserResource;
use App\Models\Period;
use App\Services\DailyRankingService;
use App\Settings\SiteSettings;
use BackedEnum;
use Filament\Forms\Components\TextInput;
use Filament\Pages\SettingsPage;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Pagination\LengthAwarePaginator;

// the ranking of the daily game (App\Services\DailyRankingService): what its points bring, then the one of the current period
class ManageDailyRankingSettings extends SettingsPage implements HasTable
{
    use InteractsWithTable;

    protected static string $settings = SiteSettings::class;

    protected static ?string $cluster = DailyGameCluster::class;

    protected static ?int $navigationSort = 1;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTrophy;

    protected static ?string $slug = 'ranking';

    protected static ?string $navigationLabel = 'Classement';

    protected static ?string $title = 'Classement du jeu du jour';

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Récompenses')
                    ->description('Chaque jour, le top 10 du jeu du jour gagne des points de classement (10 pour le 1er, 1 pour le 10e). À la clôture de la période, ils sont convertis en points Kado pour tous les joueurs qui en ont.')
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make('daily_ranking_kado_per_point')
                            ->label('Points Kado par point de classement')
                            ->numeric()
                            ->integer()
                            ->minValue(0)
                            ->required()
                            ->suffix('points Kado'),
                    ]),
            ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema
            ->components([
                $this->getFormContentComponent(),
                EmbeddedTable::make(),
            ]);
    }

    public function table(Table $table): Table
    {
        $period = $this->period();

        return $table
            ->heading('Classement de la période')
            ->description($period ? "Du {$period->start_at->format('d/m/Y')} au {$period->end_at->format('d/m/Y')}. Les points Kado sont ceux que chaque joueur recevrait à la clôture, avec le réglage enregistré." : null)
            ->records($this->standings(...))
            ->columns([
                TextColumn::make('rank')
                    ->label('Position'),
                TextColumn::make('user.display_name')
                    ->label('Joueur')
                    ->url(fn (array $record) => UserResource::getUrl('edit', ['record' => $record['user_id']])),
                TextColumn::make('points')
                    ->label('Points de classement')
                    ->numeric(),
                TextColumn::make('wins')
                    ->label('Jours gagnés')
                    ->numeric(),
                TextColumn::make('reward')
                    ->label('Points Kado')
                    ->numeric(),
            ])
            ->paginationPageOptions([25, 50, 100])
            ->defaultPaginationPageOption(25)
            ->emptyStateHeading('Aucun point de classement')
            ->emptyStateDescription($period ? 'Personne n\'a encore de points dans la période en cours.' : 'Aucune période en cours.');
    }

    // a page of the ranking, a row by player
    private function standings(int $page, int $recordsPerPage): LengthAwarePaginator
    {
        $period = $this->period();
        $ranking = app(DailyRankingService::class);
        $standings = $period ? $ranking->standings($period) : collect();

        return new LengthAwarePaginator(
            $standings->forPage($page, $recordsPerPage)
                ->mapWithKeys(fn (array $player) => [$player['user_id'] => $player + ['reward' => $ranking->rewardFor($player['points'])]]),
            $standings->count(),
            $recordsPerPage,
            $page,
        );
    }

    private function period(): ?Period
    {
        return once(fn () => app(DailyRankingService::class)->periodOfDay(today()));
    }
}
