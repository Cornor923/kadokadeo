<?php

namespace App\Filament\Pages;

use App\Enums\LocalePreference;
use App\Models\Game;
use App\Settings\SiteSettings;
use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Pages\SettingsPage;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

class ManageSiteSettings extends SettingsPage
{
    protected static string $settings = SiteSettings::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMegaphone;

    protected static string|UnitEnum|null $navigationGroup = 'Paramètres';

    protected static ?string $navigationLabel = 'Site';

    protected static ?string $title = 'Paramètres du site';

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Annonce')
                    ->description('Message affiché en haut de chaque page. Une langue sans texte montre le texte français ; sans texte français, pas d\'annonce.')
                    ->schema([
                        Toggle::make('announcement_enabled')
                            ->label('Activée'),
                        Select::make('announcement_level')
                            ->label('Style')
                            ->options([
                                'error' => 'Alerte (rose)',
                                'success' => 'Information (vert)',
                            ])
                            ->required(),
                        ...array_map(fn (LocalePreference $language) => Textarea::make("announcement_contents.{$language->value}")
                            ->label("Contenu ({$language->frenchName()})")
                            ->helperText('Markdown inline : **gras**, *italique*, [lien](https://...). Les retours à la ligne sont conservés.')
                            ->rows(4)
                            ->maxLength(2000), LocalePreference::languages()),
                    ]),
                Section::make('Parties')
                    ->columns(3)
                    ->schema([
                        TextInput::make('games_per_day')
                            ->label('Parties par jour')
                            ->helperText('Données à chaque joueur tous les jours à minuit. -1 ou 0 : illimitées.')
                            ->numeric()
                            ->integer()
                            ->minValue(-1)
                            ->required(),
                        TextInput::make('runs_max_concurrency')
                            ->label('Parties en même temps')
                            ->helperText('Parties qu\'un joueur peut avoir en cours à la fois. -1 : illimitées.')
                            ->numeric()
                            ->integer()
                            ->minValue(-1)
                            ->required(),
                        TextInput::make('runs_open_minutes')
                            ->label('Durée d\'une partie en cours')
                            ->helperText('Après ce temps, une partie pas terminée (onglet fermé) ne compte plus dans les parties en même temps.')
                            ->numeric()
                            ->integer()
                            ->minValue(1)
                            ->required()
                            ->suffix('minutes'),
                    ]),
                Section::make('Fonctionnalités')
                    ->schema([
                        Toggle::make('i18n_enabled')
                            ->label('Choix de la langue')
                            ->helperText('Désactivé : tout le site reste en français et le sélecteur de langue est masqué.'),
                        Toggle::make('achievements_enabled')
                            ->label('Succès')
                            ->helperText('Désactivés : aucune progression n\'est calculée et rien n\'est affiché aux joueurs (l\'administration des succès reste accessible).'),
                        Toggle::make('game_builds_enabled')
                            ->label('Rejouer les replays avec leur version du jeu')
                            ->helperText('Les anciennes versions des jeux sont archivées à chaque build (storage/app/game-builds). Désactivé : chaque replay est rejoué par la version actuelle. À laisser désactivé tant que la production vide storage/ à chaque déploiement.'),
                    ]),
                Section::make('Thèmes')
                    ->description('Prix des thèmes du site, achetés une fois avec des points Kado.')
                    ->columns(3)
                    ->schema(collect(config('kado.themes'))->except('base')->map(fn (array $theme, string $key) => TextInput::make("theme_prices.{$key}")
                        ->label($theme['name'])
                        ->numeric()
                        ->integer()
                        ->minValue(0)
                        ->required()
                        ->suffix('points kado'))->values()->all()),
                Section::make('Poids plume')
                    ->description('Récompenses versées à la clôture de chaque période aux joueurs ayant des plumes (une plume par jeu dominé en ligue Paradis).')
                    ->schema([
                        TextInput::make('poids_plume_jackpot')
                            ->label('Jackpot')
                            ->helperText('Partagé à parts égales entre les joueurs ayant le plus de plumes.')
                            ->numeric()
                            ->integer()
                            ->minValue(0)
                            ->required()
                            ->suffix('points kado'),
                        TextInput::make('poids_plume_shared_pool')
                            ->label('Récompense partagée')
                            ->helperText('Partagée à parts égales entre les autres joueurs ayant au moins 2 plumes (hors gagnants du jackpot).')
                            ->numeric()
                            ->integer()
                            ->minValue(0)
                            ->required()
                            ->suffix('points kado'),
                    ]),
                Section::make('Jeu du jour')
                    ->description('Chaque jour, le top 10 du jeu du jour gagne des points de classement (10 pour le 1er, 1 pour le 10e). À la clôture de la période, ils sont convertis en points kado pour tous les joueurs qui en ont.')
                    ->schema([
                        TextInput::make('daily_ranking_kado_per_point')
                            ->label('Points kado par point de classement')
                            ->numeric()
                            ->integer()
                            ->minValue(0)
                            ->required()
                            ->suffix('points kado'),
                    ]),
                Section::make('Contrat du jour')
                    ->description('Le score à battre sur le jeu du jour pour gagner des points kado, tiré au sort entre l\'étoile orange et le « Score 1500 » du jeu (l\'étoile rouge s\'il n\'est pas renseigné). Un changement compte à partir du prochain jeu du jour.')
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
                            ->suffix('points kado'),
                        TextInput::make('daily_contract_kado_max')
                            ->label('Récompense maximum')
                            ->helperText('Pour un contrat au « Score 1500 » du jeu. L\'augmenter relève toute la courbe, surtout les contrats les plus difficiles.')
                            ->numeric()
                            ->integer()
                            ->minValue(1)
                            ->gte('daily_contract_kado_min')
                            ->validationMessages(['gte' => 'La récompense maximum ne peut pas être en dessous de la récompense minimum.'])
                            ->required()
                            ->suffix('points kado'),
                        // what the settings give, while they are typed
                        View::make('filament.daily-contract-preview')
                            ->viewData(fn () => ['games' => $this->contractPreviewGames()])
                            ->columnSpanFull(),
                    ]),
                Section::make('Récompenses d\'étoiles')
                    ->description('Chaque étoile gagnée sur un jeu dans la période rapporte, dès la fin de la partie, les points kado de sa couleur et ceux des couleurs en dessous (une étoile rouge : verte + orange + rouge). Ils sont repris si la partie est déclarée trichée ou supprimée. Tout à 0 : rien n\'est versé.')
                    ->columns(2)
                    ->schema([
                        TextInput::make('star_reward_green')
                            ->label('Étoile verte')
                            ->numeric()
                            ->integer()
                            ->minValue(0)
                            ->required()
                            ->suffix('points kado'),
                        TextInput::make('star_reward_orange')
                            ->label('Étoile orange')
                            ->numeric()
                            ->integer()
                            ->minValue(0)
                            ->required()
                            ->suffix('points kado'),
                        TextInput::make('star_reward_red')
                            ->label('Étoile rouge')
                            ->numeric()
                            ->integer()
                            ->minValue(0)
                            ->required()
                            ->suffix('points kado'),
                        TextInput::make('star_reward_purple')
                            ->label('Étoile violette')
                            ->numeric()
                            ->integer()
                            ->minValue(0)
                            ->required()
                            ->suffix('points kado'),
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
