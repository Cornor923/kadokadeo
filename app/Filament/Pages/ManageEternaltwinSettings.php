<?php

namespace App\Filament\Pages;

use App\Enums\CatalogResult;
use App\Filament\Concerns\WarnsWhenAchievementsDisabled;
use App\Models\EtwinCatalogState;
use App\Services\AchievementCatalog;
use App\Services\CatalogPublisher;
use App\Settings\EternaltwinSettings;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Pages\SettingsPage;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

// what the site sends to Eternaltwin: the catalogue of the achievements, and what became of its last sending
class ManageEternaltwinSettings extends SettingsPage
{
    use WarnsWhenAchievementsDisabled;

    // the share of a limit of Eternaltwin from which the admin is warned
    private const WARNING_SHARE = 0.9;

    protected static string $settings = EternaltwinSettings::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGlobeAlt;

    protected static string|UnitEnum|null $navigationGroup = 'Paramètres';

    protected static ?string $navigationLabel = 'Eternaltwin';

    protected static ?string $title = 'Paramètres d\'Eternaltwin';

    public function form(Schema $schema): Schema
    {
        $state = fn (): EtwinCatalogState => EtwinCatalogState::current();

        ['stats' => $stats, 'goals' => $goals] = app(AchievementCatalog::class)->size();

        return $schema
            ->components([
                Section::make('Catalogue des succès')
                    ->description(fn () => static::achievementsDisabledNotice())
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        Toggle::make('catalog_enabled')
                            ->label('Publier le catalogue auprès d\'Eternaltwin')
                            ->helperText('La liste des succès des jeux ouverts et du site, avec leurs textes traduits, envoyée chaque heure si elle a changé. Désactivée : rien n\'est envoyé, Eternaltwin garde le dernier catalogue.')
                            ->columnSpanFull(),
                        TextEntry::make('stats')
                            ->label('Succès du catalogue actuel')
                            ->state(self::ofLimit($stats, AchievementCatalog::MAX_STATS))
                            ->color(self::isNear($stats, AchievementCatalog::MAX_STATS) ? 'danger' : null)
                            ->helperText(self::limitWarning($stats, AchievementCatalog::MAX_STATS)),
                        TextEntry::make('goals')
                            ->label('Paliers du catalogue actuel')
                            ->state(self::ofLimit($goals, AchievementCatalog::MAX_GOALS))
                            ->color(self::isNear($goals, AchievementCatalog::MAX_GOALS) ? 'danger' : null)
                            ->helperText(self::limitWarning($goals, AchievementCatalog::MAX_GOALS)),
                    ]),

                Section::make('Dernier envoi')
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('result')
                            ->label('Résultat')
                            ->state(fn () => $state()->result)
                            ->badge()
                            ->placeholder('Aucun envoi'),
                        TextEntry::make('attempted_at')
                            ->label('Date')
                            ->state(fn () => $state()->attempted_at)
                            ->dateTime('d/m/Y H:i:s')
                            ->placeholder('—'),
                        TextEntry::make('sent')
                            ->label('Contenu')
                            ->state(fn () => $state()->result === null ? null : "{$state()->stats_count} succès, {$state()->goals_count} paliers")
                            ->placeholder('—'),
                        TextEntry::make('accepted_at')
                            ->label('Dernier catalogue accepté par Eternaltwin')
                            ->state(fn () => $state()->accepted_at)
                            ->dateTime('d/m/Y H:i:s')
                            ->placeholder('Aucun'),
                        TextEntry::make('error')
                            ->label('Erreur')
                            ->state(fn () => $state()->error)
                            ->color('danger')
                            ->visible(fn () => $state()->error !== null)
                            ->columnSpanFull(),
                        TextEntry::make('details')
                            ->label('Détail du refus')
                            ->state(fn () => $state()->details)
                            ->bulleted()
                            ->visible(fn () => ($state()->details ?? []) !== [])
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('publish')
                ->label('Publier maintenant')
                ->icon(Heroicon::OutlinedCloudArrowUp)
                ->requiresConfirmation()
                ->modalHeading('Publier le catalogue')
                ->modalDescription('Le catalogue actuel remplace celui d\'Eternaltwin, même s\'il n\'a pas changé.')
                ->modalSubmitActionLabel('Publier')
                ->action(function (CatalogPublisher $publisher) {
                    $result = $publisher->publish(evenUnchanged: true);
                    Notification::make()
                        ->title($result->getLabel())
                        ->body($result === CatalogResult::DISABLED ? 'Activez la publication et enregistrez d\'abord.' : null)
                        ->status($result->getColor())
                        ->send();
                }),
        ];
    }

    private static function ofLimit(int $count, int $max): string
    {
        return "{$count} sur {$max}";
    }

    private static function isNear(int $count, int $max): bool
    {
        return $count >= $max * self::WARNING_SHARE;
    }

    private static function limitWarning(int $count, int $max): ?string
    {
        return match (true) {
            $count > $max => 'La limite d\'Eternaltwin est dépassée : le catalogue n\'est plus envoyé.',
            self::isNear($count, $max) => 'La limite d\'Eternaltwin est proche : au-delà, le catalogue n\'est plus envoyé. À voir avec Eternaltwin.',
            default => null,
        };
    }
}
