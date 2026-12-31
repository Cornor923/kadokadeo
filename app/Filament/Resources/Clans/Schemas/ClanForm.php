<?php

namespace App\Filament\Resources\Clans\Schemas;

use App\Models\Clan;
use App\Models\User;
use App\Rules\ClanName;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

// created by the admin (CreateClan: free, App\Services\ClanService::createByAdmin) or changed (EditClan: the leader through
// ClanService::setLeaderByAdmin)
class ClanForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label('Nom')
                    ->helperText('Lettres, chiffres, espaces et - \' . ! ? (les lettres du nom sur la page du clan).')
                    ->required()
                    ->minLength(3)
                    ->maxLength(32)
                    ->dehydrateStateUsing(fn ($state) => ClanName::normalize($state))
                    ->rule(fn (?Clan $record) => new ClanName($record?->id)),
                // created: a player without a clan, who becomes its first member
                Select::make('leader_id')
                    ->label('Chef de clan')
                    ->helperText('Un joueur sans clan, qui en devient le premier membre. Ses candidatures en attente sont annulées et remboursées.')
                    ->searchable()
                    ->getSearchResultsUsing(fn (string $search) => self::playersWithoutClan($search))
                    ->getOptionLabelUsing(fn ($value) => User::query()->find($value)?->display_name)
                    ->required()
                    ->visibleOn('create'),
                // changed: one of its members, the former leader becomes a right hand
                Select::make('leader_id')
                    ->label('Chef de clan')
                    ->helperText('Un membre du clan. L\'ancien chef devient bras droit.')
                    // (not ->relationship(): it would set leader_id itself after EditClan::handleRecordUpdate)
                    ->options(fn (?Clan $record) => User::query()
                        ->whereHas('clanMember', fn ($q) => $q->where('clan_id', $record?->id))
                        ->orderBy('display_name')
                        ->pluck('display_name', 'id')
                        ->all())
                    ->searchable()
                    ->required()
                    ->visibleOn('edit'),
                Toggle::make('is_recruiting')
                    ->label('Recrute')
                    ->default(true),
                // the paid clan games given by the members, distributed by the leader and the right hands
                TextInput::make('clan_games')
                    ->label('Coffre (parties de clan)')
                    ->helperText('Parties données par les membres, que le chef et ses bras droits distribuent.')
                    ->required()
                    ->integer()
                    ->minValue(0)
                    ->visibleOn('edit'),
                Textarea::make('description')
                    ->label('Présentation')
                    ->rows(8)
                    ->columnSpanFull(),
            ]);
    }

    // the players a clan can take (ClanService::addMembersByAdmin): in no clan, found by their name
    /**
     * @return array<int, string>
     */
    public static function playersWithoutClan(string $search): array
    {
        return User::query()
            ->whereDoesntHave('clanMember')
            ->whereLike('display_name', "%{$search}%")
            ->orderBy('display_name')
            ->limit(50)
            ->pluck('display_name', 'id')
            ->all();
    }
}
