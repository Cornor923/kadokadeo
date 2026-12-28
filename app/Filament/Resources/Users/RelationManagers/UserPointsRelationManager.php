<?php

namespace App\Filament\Resources\Users\RelationManagers;

use App\Enums\KadoPointReason;
use App\Filament\Resources\Clans\ClanResource;
use App\Filament\Resources\Runs\RunResource;
use App\Filament\Resources\Users\UserResource;
use App\Models\Clan;
use App\Models\Period;
use App\Models\Run;
use App\Models\User;
use App\Models\UserPoint;
use App\Services\SkinService;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class UserPointsRelationManager extends RelationManager
{
    protected static string $relationship = 'userPoints';

    protected static ?string $title = 'Kado points';

    protected static ?string $modelLabel = 'transaction';

    protected static ?string $pluralModelLabel = 'transactions';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('id')
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query
                ->with(['period'])
                ->selectRaw('*, sum(delta) over (order by id) as balance'))
            ->columns([
                TextColumn::make('created_at')
                    ->label('Date')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
                TextColumn::make('reason')
                    ->label('Raison')
                    ->formatStateUsing(function (string $state): string {
                        $enum = KadoPointReason::tryFrom($state);

                        return $enum?->getLabel() ?? $state;
                    })
                    ->searchable(),
                TextColumn::make('delta')
                    ->label('Montant')
                    ->formatStateUsing(fn (int $state): string => $state > 0 ? "+{$state}" : (string) $state)
                    ->color(fn (int $state): string => $state > 0 ? 'success' : ($state < 0 ? 'danger' : 'gray'))
                    ->sortable(),
                TextColumn::make('balance')
                    ->label('Solde')
                    ->numeric()
                    ->sortable(false),
                TextColumn::make('source_label')
                    ->label('Source')
                    ->state(fn (UserPoint $record): string => self::sourceLabel($record))
                    ->url(fn (UserPoint $record): ?string => self::sourceUrl($record)),
                TextColumn::make('period.start_at')
                    ->label('Période')
                    ->placeholder('-')
                    ->dateTime('d/m/Y')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('reason')
                    ->label('Raison')
                    ->options(
                        collect(KadoPointReason::cases())
                            ->mapWithKeys(fn (KadoPointReason $r) => [$r->value => $r->getLabel()])
                            ->all()
                    ),
                SelectFilter::make('period_id')
                    ->label('Période')
                    ->options(fn () => Period::query()
                        ->orderByDesc('start_at')
                        ->pluck('start_at', 'id')
                        ->map(fn ($date) => $date->format('d/m/Y'))
                        ->all()),
            ]);
    }

    private static function sourceLabel(UserPoint $record): string
    {
        if (!$record->source_type) {
            return '-';
        }

        if (!str_contains($record->source_type, '\\')) {
            return match ($record->source_type) {
                'game star' => "Étoile (#{$record->source_id})",
                'theme' => "Thème : {$record->source_id}",
                'skin' => 'Skin de pseudo : '.SkinService::adminName((string) $record->source_id),
                'clan_games' => 'Parties de clan',
                default => "{$record->source_type} #{$record->source_id}",
            };
        }

        /** @var Model|null $source */
        $source = $record->source;

        if ($source instanceof Run) {
            return "Partie #{$source->id} ({$source->game->name})";
        }

        if ($source instanceof User) {
            return "Admin : {$source->display_name}";
        }

        if ($source instanceof Clan) {
            return "Clan : {$source->name}";
        }

        if ($source instanceof Model) {
            return class_basename($source)." #{$source->getKey()}";
        }

        return class_basename($record->source_type)." #{$record->source_id}";
    }

    private static function sourceUrl(UserPoint $record): ?string
    {
        if (!$record->source_type || !str_contains($record->source_type, '\\')) {
            return null;
        }

        /** @var Model|null $source */
        $source = $record->source;

        if ($source instanceof Run) {
            return RunResource::getUrl('view', ['record' => $source]);
        }

        if ($source instanceof User) {
            return UserResource::getUrl('edit', ['record' => $source]);
        }

        if ($source instanceof Clan) {
            return ClanResource::getUrl('edit', ['record' => $source]);
        }

        return null;
    }
}
