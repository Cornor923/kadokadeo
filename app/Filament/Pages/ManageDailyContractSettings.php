<?php

namespace App\Filament\Pages;

use App\Filament\Clusters\DailyGameCluster;
use App\Models\Game;
use App\Settings\SiteSettings;
use BackedEnum;
use Filament\Forms\Components\TextInput;
use Filament\Pages\SettingsPage;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

// the contract of the daily game (App\Services\DailyContract): its draw and its Kado points
class ManageDailyContractSettings extends SettingsPage
{
    protected static string $settings = SiteSettings::class;

    protected static ?string $cluster = DailyGameCluster::class;

    protected static ?int $navigationSort = 2;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentCheck;

    protected static ?string $slug = 'contracts';

    protected static ?string $navigationLabel = 'Contrats';

    protected static ?string $title = 'Contrats du jeu du jour';

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Contrat')
                    ->description('Le score à battre sur le jeu du jour pour gagner des points Kado, tiré au sort entre l\'étoile orange et le « Score 1500 » du jeu (l\'étoile rouge s\'il n\'est pas renseigné). Un changement compte à partir du prochain jeu du jour.')
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make('daily_contract_lambda')
                            ->label('Pente de la difficulté (λ)')
                            ->helperText('Plus elle est grande, plus les contrats faciles (proches de l\'étoile orange) sont fréquents. Proche de 0 : toutes les difficultés ont la même chance.')
                            ->numeric()
                            ->minValue(0.01)
                            ->required(),
                        TextInput::make('daily_contract_kado_exponent')
                            ->label('Exposant de la récompense')
                            ->helperText('Plus il est grand, moins les contrats intermédiaires rapportent : les points se concentrent sur les plus difficiles.')
                            ->numeric()
                            ->minValue(0.01)
                            ->required(),
                        TextInput::make('daily_contract_kado_min')
                            ->label('Récompense minimum')
                            ->helperText('Ce que rapporte au moins un contrat. L\'augmenter relève les contrats les plus faciles.')
                            ->numeric()
                            ->integer()
                            ->minValue(1)
                            ->required()
                            ->suffix('points Kado'),
                        TextInput::make('daily_contract_kado_max')
                            ->label('Récompense maximum')
                            ->helperText('Pour un contrat au « Score 1500 » du jeu. L\'augmenter relève toute la courbe, surtout les contrats les plus difficiles.')
                            ->numeric()
                            ->integer()
                            ->minValue(1)
                            ->gte('daily_contract_kado_min')
                            ->validationMessages(['gte' => 'La récompense maximum ne peut pas être en dessous de la récompense minimum.'])
                            ->required()
                            ->suffix('points Kado'),
                        // what the settings give, while they are typed
                        View::make('filament.daily-contract-preview')
                            ->viewData(fn () => ['games' => $this->contractPreviewGames()])
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    /**
     * The games shown by the preview of the contract, with their stars in order.
     *
     * @return list<array{name: string, stars: list<int>, score1500: ?int}>
     */
    private function contractPreviewGames(): array
    {
        $games = Game::query()->where('is_active', true)->orderBy('name')->get()
            ->filter(fn (Game $game) => count($game->stars ?? []) === 3)
            ->map(fn (Game $game) => [
                'name' => $game->name,
                'stars' => collect($game->stars)->map(fn ($star) => (int) $star)->sort()->values()->all(),
                'score1500' => $game->score_rankv1,
            ])
            ->values()->all();

        return $games ?: [['name' => 'Jeu d\'exemple', 'stars' => [16847, 28881, 34898], 'score1500' => 58000]];
    }
}
