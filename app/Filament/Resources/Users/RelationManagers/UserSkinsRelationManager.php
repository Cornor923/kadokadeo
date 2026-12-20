<?php

namespace App\Filament\Resources\Users\RelationManagers;

use App\Enums\SkinOrigin;
use App\Filament\Resources\Users\UserResource;
use App\Models\AchievementLevel;
use App\Models\User;
use App\Models\UserSkin;
use App\Services\SkinService;
use App\Settings\SkinSettings;
use App\Support\AchievementTexts;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

// the skins of the name of the player, one row by origin, given and removed through App\Services\SkinService only
class UserSkinsRelationManager extends RelationManager
{
    protected static string $relationship = 'userSkins';

    protected static ?string $title = 'Skins de pseudo';

    protected static ?string $modelLabel = 'skin de pseudo';

    protected static ?string $pluralModelLabel = 'skins de pseudo';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('skin')
            ->description(fn (): ?string => self::enabled() ? null : 'Les skins de pseudo sont désactivés (« Paramètres > Boutique > Skins de pseudo ») : le joueur ne voit ni les siens ni ceux des autres.')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['admin', 'achievementLevel.achievement.game']))
            ->defaultSort('created_at', 'desc')
            ->emptyStateHeading('Aucun skin de pseudo')
            ->columns([
                TextColumn::make('skin')
                    ->label('Skin')
                    ->formatStateUsing(fn (string $state): string => SkinService::adminName($state))
                    ->sortable(),
                TextColumn::make('state')
                    ->label('État')
                    ->badge()
                    ->state(fn (UserSkin $record): string => match (true) {
                        $record->revoked_at !== null => 'Retiré',
                        !array_key_exists($record->skin, config('kado.skins')) => 'Hors catalogue',
                        $record->skin === $this->player()->skin => 'Porté',
                        default => 'Possédé',
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'Porté' => 'success',
                        'Possédé' => 'info',
                        default => 'gray',
                    })
                    ->tooltip(fn (UserSkin $record): ?string => $record->revoked_at === null
                        ? null
                        : "Retiré par un admin le {$record->revoked_at->format('d/m/Y H:i')} : aucun palier déjà atteint ne le redonnera."),
                TextColumn::make('origin')
                    ->label('Origine')
                    ->sortable(),
                TextColumn::make('source')
                    ->label('Donné par')
                    ->placeholder('-')
                    ->state(fn (UserSkin $record): ?string => match ($record->origin) {
                        SkinOrigin::ADMIN => $record->admin->display_name ?? "Admin supprimé (n° {$record->source_id})",
                        SkinOrigin::ACHIEVEMENT => self::levelName($record->achievementLevel) ?? "Palier supprimé (n° {$record->source_id})",
                        SkinOrigin::PURCHASE => null,
                    })
                    ->url(fn (UserSkin $record): ?string => $record->origin === SkinOrigin::ADMIN && $record->admin !== null
                        ? UserResource::getUrl('edit', ['record' => $record->admin])
                        : null)
                    ->wrap(),
                TextColumn::make('created_at')
                    ->label('Obtenu le')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
            ])
            ->headerActions([$this->giveAction()])
            ->recordActions([$this->revokeAction()]);
    }

    private function giveAction(): Action
    {
        return Action::make('giveSkin')
            ->label('Donner un skin')
            ->icon(Heroicon::OutlinedGift)
            ->modalHeading(fn () => "Donner un skin de pseudo à {$this->player()->display_name}")
            ->modalDescription(fn () => self::enabled()
                ? 'Le joueur reçoit une notification, sauf s\'il possède déjà ce skin. Il choisit lui-même de le porter.'
                : 'Les skins de pseudo sont désactivés (« Paramètres > Boutique > Skins de pseudo ») : le don est enregistré, mais le joueur ne reçoit pas de notification, même plus tard, et ne verra son skin qu\'une fois les skins activés.')
            ->modalSubmitActionLabel('Donner')
            ->schema([
                Select::make('skin')
                    ->label('Skin')
                    ->options(fn () => SkinService::adminNames())
                    ->required(),
            ])
            ->action(function (array $data, SkinService $skins): void {
                $player = $this->player();
                /** @var User $admin */
                $admin = auth()->user();
                $owned = $skins->owns($player, $data['skin']);

                if (!$skins->grant($player, $data['skin'], $admin)) {
                    Notification::make()
                        ->title('Rien n\'a été donné.')
                        ->body('Vous avez déjà donné ce skin à ce joueur.')
                        ->warning()
                        ->send();

                    return;
                }

                Notification::make()
                    ->title('« '.SkinService::adminName($data['skin']).' » a été donné.')
                    ->body(match (true) {
                        $owned => 'Le joueur possédait déjà ce skin : votre don s\'ajoute à ses origines, sans notification.',
                        !self::enabled() => 'Les skins de pseudo sont désactivés : le joueur n\'a pas reçu de notification.',
                        default => 'Le joueur a reçu une notification.',
                    })
                    ->success()
                    ->send();
            });
    }

    // the skin, not the row: all its origins go
    private function revokeAction(): Action
    {
        return Action::make('revokeSkin')
            ->label('Retirer')
            ->icon(Heroicon::OutlinedTrash)
            ->color('danger')
            ->visible(fn (UserSkin $record): bool => $record->revoked_at === null)
            ->requiresConfirmation()
            ->modalHeading(fn (UserSkin $record) => 'Retirer « '.SkinService::adminName($record->skin)." » à {$this->player()->display_name} ?")
            ->modalDescription('Le joueur perd ce skin quelle que soit son origine (achat, palier et dons à la fois), et ne le porte plus. Il ne reçoit pas de notification. Un achat n\'est pas remboursé : « Ajuster les points Kado », en haut de la page, existe pour cela.')
            ->modalSubmitActionLabel('Retirer')
            ->action(function (UserSkin $record, SkinService $skins): void {
                $skins->revoke($this->player(), $record->skin);

                Notification::make()
                    ->title('« '.SkinService::adminName($record->skin).' » a été retiré.')
                    ->success()
                    ->send();
            });
    }

    private function player(): User
    {
        /** @var User $player */
        $player = $this->getOwnerRecord();

        return $player;
    }

    // "Interwheel : Plus haut que haut (palier 2)", null for a level deleted
    private static function levelName(?AchievementLevel $level): ?string
    {
        $achievement = $level?->achievement;
        if ($achievement === null) {
            return null;
        }

        return ($achievement->game->name ?? 'Tous les jeux').' : '.app(AchievementTexts::class)->title($level, AchievementTexts::SOURCE_LANGUAGE)." (palier {$level->level})";
    }

    private static function enabled(): bool
    {
        return app(SkinSettings::class)->enabled;
    }
}
