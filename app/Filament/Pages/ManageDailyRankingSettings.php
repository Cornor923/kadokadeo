<?php

namespace App\Filament\Pages;

use App\Filament\Clusters\DailyGameCluster;
use App\Filament\Resources\Users\UserResource;
use App\Models\DailyRankingResult;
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
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

// the ranking of the daily game (App\Services\DailyRankingService): what its points bring, then the one of a period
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
        return $table
            ->heading('Classement de la période')
            ->description(fn () => match (true) {
                !$this->shownPeriod() => null,
                $this->isPaid() => 'Période clôturée : les points Kado sont ceux qui ont été versés.',
                default => 'Les points Kado sont ceux que chaque joueur recevrait à la clôture, avec le réglage enregistré.',
            })
            ->records($this->standings(...))
            ->filters([
                SelectFilter::make('period')
                    ->label('Période')
                    ->options(fn () => $this->periods()->map($this->periodLabel(...))->all())
                    ->default(fn () => $this->periods()->keys()->first())
                    ->selectablePlaceholder(false)
                    // (the select is always shown)
                    ->indicateUsing(fn () => []),
            ], layout: FiltersLayout::AboveContent)
            ->filtersFormColumns(2)
            ->deferFilters(false)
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
                    ->numeric()
                    // (not kept at the close)
                    ->hidden(fn () => $this->isPaid()),
                TextColumn::make('reward')
                    ->label('Points Kado')
                    ->numeric(),
            ])
            ->paginationPageOptions([25, 50, 100])
            ->defaultPaginationPageOption(25)
            ->emptyStateHeading('Aucun point de classement')
            ->emptyStateDescription(fn () => $this->shownPeriod() ? 'Personne n\'a encore de points dans la période en cours.' : 'Aucune période en cours.');
    }

    // a page of the ranking, a row by player
    private function standings(int $page, int $recordsPerPage): LengthAwarePaginator
    {
        $period = $this->shownPeriod();
        $players = match (true) {
            !$period => collect(),
            $this->isPaid() => $this->paidStandings($period),
            default => $this->currentStandings($period),
        };

        return new LengthAwarePaginator($players->forPage($page, $recordsPerPage)->keyBy('user_id'), $players->count(), $recordsPerPage, $page);
    }

    private function currentStandings(Period $period): Collection
    {
        $ranking = app(DailyRankingService::class);

        return $ranking->standings($period)
            ->map(fn (array $player) => $player + ['reward' => $ranking->rewardFor($player['points'])]);
    }

    // what the close wrote: neither the runs nor the settings of today change it
    private function paidStandings(Period $period): Collection
    {
        // (written in the order of the ranking)
        return $period->dailyRankingResults()->with('user:id,display_name')->orderBy('id')->get()
            ->map(fn (DailyRankingResult $result) => [
                'rank' => $result->rank_position,
                'user_id' => $result->user_id,
                'user' => ['display_name' => $result->user->display_name],
                'points' => $result->points,
                'reward' => $result->reward,
            ])
            ->toBase();
    }

    /**
     * The current period, then the closed ones whose ranking was paid, the last one first.
     *
     * @return Collection<int, Period>
     */
    private function periods(): Collection
    {
        return once(fn () => Period::query()->whereHas('dailyRankingResults')->orderByDesc('end_at')->get()
            ->toBase()
            ->prepend(app(DailyRankingService::class)->periodOfDay(today()))
            ->filter()
            ->keyBy('id'));
    }

    private function periodLabel(Period $period): string
    {
        $dates = "Du {$period->start_at->format('d/m/Y')} au {$period->end_at->format('d/m/Y')}";

        return $period->isOver() ? $dates : "{$dates} (en cours)";
    }

    private function shownPeriod(): ?Period
    {
        return $this->periods()->get((int) ($this->getTableFilterState('period')['value'] ?? 0));
    }

    private function isPaid(): bool
    {
        return (bool) $this->shownPeriod()?->dailyRankingResults()->exists();
    }
}
