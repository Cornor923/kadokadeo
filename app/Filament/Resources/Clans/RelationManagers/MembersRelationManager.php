<?php

namespace App\Filament\Resources\Clans\RelationManagers;

use App\Enums\ClanRole;
use App\Exceptions\ClanException;
use App\Filament\Resources\Clans\Schemas\ClanForm;
use App\Filament\Resources\Users\UserResource;
use App\Models\Clan;
use App\Models\ClanMember;
use App\Models\Period;
use App\Models\User;
use App\Services\ClanService;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

// the members of the clan with their stats of a period (clan_member_stats, the current period by default), as on the
// "Membres" page of the clan; the admin adds players without a clan, removes members, names right hands (the
// *ByAdmin methods of App\Services\ClanService; the leader is changed on the form of the clan)
class MembersRelationManager extends RelationManager
{
    protected static string $relationship = 'members';

    protected static ?string $title = 'Membres';

    protected static ?string $modelLabel = 'membre';

    protected static ?string $pluralModelLabel = 'membres';

    // the period of the stats: the one of the filter
    private function statsPeriodId(): ?int
    {
        $value = $this->getTableFilterState('period_id')['value'] ?? null;

        return $value ? (int) $value : Period::current()->value('id');
    }

    public function table(Table $table): Table
    {
        /** @var Clan $clan */
        $clan = $this->getOwnerRecord();

        return $table
            ->modifyQueryUsing(fn ($query) => $query
                ->with('user')
                ->leftJoin('clan_member_stats as stats', function ($join) {
                    $join->on('stats.clan_id', '=', 'clan_members.clan_id')
                        ->on('stats.user_id', '=', 'clan_members.user_id')
                        ->where('stats.period_id', '=', $this->statsPeriodId());
                })
                ->select('clan_members.*')
                // 1 point by step of mission + the points of the attacks and the defenses
                ->selectRaw('COALESCE(stats.mission_steps, 0) + COALESCE(stats.performance, 0) as stat_points')
                ->selectRaw('COALESCE(stats.performance, 0) as stat_performance')
                ->selectRaw('COALESCE(stats.mission_steps, 0) as stat_mission_steps')
                ->selectRaw('COALESCE(stats.attacks, 0) as stat_attacks')
                ->selectRaw('COALESCE(stats.attacks_won, 0) as stat_attacks_won')
                ->selectRaw('COALESCE(stats.defenses, 0) as stat_defenses')
                ->selectRaw('COALESCE(stats.defenses_won, 0) as stat_defenses_won')
                ->selectRaw('COALESCE(stats.reward, 0) as stat_reward'))
            ->defaultSort('stat_points', 'desc')
            ->columns([
                TextColumn::make('user.display_name')
                    ->label('Membre')
                    ->searchable(),
                TextColumn::make('role')
                    ->label('Rôle')
                    ->state(fn (ClanMember $record) => $record->roleIn($clan))
                    ->badge()
                    ->color(fn ($state) => match ($state) {
                        ClanRole::LEADER => 'warning',
                        ClanRole::RIGHT_HAND => 'info',
                        default => 'gray',
                    }),
                TextColumn::make('combat_role')
                    ->label('Siège')
                    ->placeholder('—'),
                TextColumn::make('stat_points')
                    ->label('Points')
                    ->tooltip('1 point par étape de mission réussie + les points de ses attaques et de ses défenses réussies')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('stat_performance')
                    ->label('Performance')
                    ->tooltip('Points rapportés par ses attaques + points sauvés par ses défenses')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('stat_mission_steps')
                    ->label('Étapes de mission')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('stat_attacks_won')
                    ->label('Attaques réussies')
                    ->formatStateUsing(fn ($state, ClanMember $record) => "{$state} / {$record->stat_attacks}")
                    ->sortable(),
                TextColumn::make('stat_defenses_won')
                    ->label('Défenses réussies')
                    ->formatStateUsing(fn ($state, ClanMember $record) => "{$state} / {$record->stat_defenses}")
                    ->sortable(),
                TextColumn::make('stat_reward')
                    ->label('Récompense')
                    ->tooltip('Points Kado reçus à la fin de la période')
                    ->numeric()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('status')
                    ->label('Statut')
                    ->placeholder('—')
                    ->limit(30)
                    ->toggleable(),
                IconColumn::make('is_new')
                    ->label('Nouveau')
                    ->tooltip('Arrivé pendant la période en cours : il ne peut pas quitter le clan ni en être exclu avant la suivante')
                    ->state(fn (ClanMember $record) => $record->joined_period_id !== null && $record->joined_period_id === Period::current()->value('id'))
                    ->boolean()
                    ->toggleable(),
                TextColumn::make('created_at')
                    ->label('Membre depuis')
                    ->date()
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('period_id')
                    ->label('Stats de la période')
                    ->options(fn () => Period::query()->orderByDesc('id')->limit(30)->pluck('id', 'id')->map(fn ($id) => "Période {$id}")->all())
                    ->default(fn () => Period::current()->value('id'))
                    // (it chooses the stats joined above, not the members)
                    ->query(fn ($query) => $query),
            ])
            ->headerActions([
                Action::make('add')
                    ->label('Ajouter des membres')
                    ->icon(Heroicon::OutlinedUserPlus)
                    ->modalHeading('Ajouter des membres')
                    ->modalDescription('Des joueurs sans clan, ajoutés comme simples membres. Ils peuvent quitter le clan ou en être exclus tout de suite. Leurs candidatures en attente sont annulées et remboursées, et une notification de l\'équipe les prévient.')
                    ->modalSubmitActionLabel('Ajouter')
                    ->schema([
                        Select::make('user_ids')
                            ->label('Joueurs')
                            ->multiple()
                            ->searchable()
                            ->getSearchResultsUsing(fn (string $search) => ClanForm::playersWithoutClan($search))
                            ->getOptionLabelsUsing(fn (array $values) => User::query()->whereKey($values)->pluck('display_name', 'id')->all())
                            ->required(),
                    ])
                    ->action(function (array $data, Action $action) use ($clan): void {
                        $this->run($action, fn (ClanService $clans) => $clans->addMembersByAdmin($clan, User::query()->whereKey($data['user_ids'])->get()));
                        Notification::make()->title(count($data['user_ids']) > 1 ? 'Membres ajoutés.' : 'Membre ajouté.')->success()->send();
                    }),
            ])
            ->recordActions([
                Action::make('user')
                    ->label('Joueur')
                    ->icon(Heroicon::OutlinedUser)
                    ->color('gray')
                    ->url(fn (ClanMember $record) => UserResource::getUrl('edit', ['record' => $record->user_id])),
                Action::make('role')
                    ->label(fn (ClanMember $record) => $record->role === ClanRole::RIGHT_HAND ? 'Rendre membre' : 'Nommer bras droit')
                    ->icon(Heroicon::OutlinedShieldCheck)
                    ->color('info')
                    ->hidden(fn (ClanMember $record) => $record->user_id === $clan->leader_id)
                    ->action(function (ClanMember $record, Action $action) use ($clan): void {
                        $role = $record->role === ClanRole::RIGHT_HAND ? ClanRole::MEMBER : ClanRole::RIGHT_HAND;
                        $this->run($action, fn (ClanService $clans) => $clans->setRoleByAdmin($clan, $record->user, $role));
                        Notification::make()->title($role === ClanRole::RIGHT_HAND ? 'Nommé bras droit.' : 'Rendu simple membre.')->success()->send();
                    }),
                Action::make('remove')
                    ->label('Retirer du clan')
                    ->icon(Heroicon::OutlinedUserMinus)
                    ->color('danger')
                    ->hidden(fn (ClanMember $record) => $record->user_id === $clan->leader_id)
                    ->requiresConfirmation()
                    ->modalHeading(fn (ClanMember $record) => "Retirer {$record->user->display_name} du clan")
                    ->modalDescription('Même s\'il vient d\'arriver. Ses parties de clan demandées sont oubliées, celles qu\'il a commencées ne comptent plus pour le clan. Ses statistiques de la période restent. Une notification de l\'équipe le prévient.')
                    ->modalSubmitActionLabel('Retirer')
                    ->action(function (ClanMember $record, Action $action) use ($clan): void {
                        $this->run($action, fn (ClanService $clans) => $clans->removeMemberByAdmin($clan, $record->user));
                        Notification::make()->title('Membre retiré du clan.')->success()->send();
                    }),
            ]);
    }

    // a refusal of the service (ClanException): told, the action stopped
    private function run(Action $action, callable $change): void
    {
        try {
            $change(app(ClanService::class));
        } catch (ClanException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
            $action->halt();
        }
    }
}
