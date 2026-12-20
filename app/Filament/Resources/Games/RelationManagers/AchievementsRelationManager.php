<?php

namespace App\Filament\Resources\Games\RelationManagers;

use App\Enums\AchievementCategory;
use App\Enums\AchievementProgressScope;
use App\Filament\Concerns\WarnsWhenAchievementsDisabled;
use App\Jobs\GiveLevelSkin;
use App\Models\Achievement;
use App\Models\AchievementLevel;
use App\Services\SkinService;
use App\Settings\SkinSettings;
use App\Support\AchievementTexts;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class AchievementsRelationManager extends RelationManager
{
    use WarnsWhenAchievementsDisabled;

    protected static string $relationship = 'achievements';

    protected static ?string $title = 'Succès';

    protected static ?string $modelLabel = 'succès';

    protected static ?string $pluralModelLabel = 'succès';

    /** @var array<int, ?string> the skins of the levels before the form is saved, by level id */
    private array $skinsBefore = [];

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('key')
                    ->label('Clé')
                    ->required()
                    ->maxLength(96),
                Select::make('category')
                    ->label('Catégorie')
                    ->options(AchievementCategory::class)
                    ->required(),
                Select::make('progress_scope')
                    ->label('Progression')
                    ->options(AchievementProgressScope::class)
                    ->required(),
                Toggle::make('is_active')
                    ->label('Actif')
                    ->required(),
                Repeater::make('levels')
                    ->label('Paliers')
                    ->helperText('Les titres et les descriptions viennent des fichiers de traduction : ils ne se modifient pas ici.')
                    ->relationship('levels')
                    ->schema([
                        TextInput::make('level')
                            ->label('Palier')
                            ->required()
                            ->integer()
                            ->minValue(1)
                            ->live(onBlur: true)
                            ->afterStateUpdated(fn (Set $set) => $set('give_skin', false)),
                        TextInput::make('target')
                            ->label('Objectif')
                            ->required()
                            ->numeric()
                            ->minValue(1),
                        TextInput::make('reward')
                            ->label('Récompense (kadopoints)')
                            ->required()
                            ->numeric()
                            ->minValue(0),
                        Select::make('skin')
                            ->label('Skin de pseudo')
                            ->placeholder('Aucun')
                            ->options(fn (?AchievementLevel $record): array => self::skinOptions($record))
                            ->live()
                            ->afterStateUpdated(fn (Set $set) => $set('give_skin', false)),
                        // the players who have the level already: how many receive the skin, confirmed before it is given
                        Checkbox::make('give_skin')
                            ->label(fn (?AchievementLevel $record, Get $get): string => self::playersText($this->receivers($record, $get), 'recevra', 'recevront').' ce skin dès l\'enregistrement. Je confirme.')
                            ->helperText(fn (): string => app(SkinSettings::class)->enabled
                                ? 'Ils ont déjà atteint ce palier. Chacun reçoit une notification, sauf s\'il possède déjà ce skin. Enlever le lien ensuite ne le leur reprendra pas.'
                                : 'Ils ont déjà atteint ce palier. Les skins de pseudo sont désactivés (« Paramètres > Skins ») : ils ne reçoivent pas de notification, même plus tard. Enlever le lien ensuite ne leur reprendra pas le skin.')
                            ->visible(fn (?AchievementLevel $record, Get $get): bool => $this->receivers($record, $get) > 0)
                            ->accepted()
                            ->validationMessages(['accepted' => 'Confirmez le don du skin, ou remettez le skin d\'avant.'])
                            ->dehydrated(false)
                            ->columnSpanFull(),
                        TextEntry::make('title')
                            ->label('Titre')
                            ->state(fn (?AchievementLevel $record): ?string => $record === null ? null : self::texts()->title($record, AchievementTexts::SOURCE_LANGUAGE))
                            ->placeholder('Après l\'enregistrement'),
                        TextEntry::make('description')
                            ->label('Description')
                            ->state(fn (?AchievementLevel $record): ?string => $record === null ? null : self::texts()->description($record, AchievementTexts::SOURCE_LANGUAGE))
                            ->placeholder('Aucune')
                            ->columnSpanFull(),
                    ])
                    ->columns(2)
                    ->defaultItems(0)
                    ->reorderable(false)
                    ->collapsible()
                    ->itemLabel(fn (?array $state): ?string => isset($state['level']) ? 'Palier '.$state['level'] : null)
                    ->columnSpanFull(),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('key')
            ->description(fn () => static::achievementsDisabledNotice())
            ->columns([
                ImageColumn::make('level_icons')
                    ->label('Icônes')
                    ->state(fn ($record) => $record->levels
                        ->map(fn ($level) => $level->icon)
                        ->filter()
                        ->values()
                        ->all()
                    )
                    ->square()
                    ->checkFileExistence(false),
                TextColumn::make('id')
                    ->label('ID')
                    ->sortable(),
                TextColumn::make('name')
                    ->label('Nom')
                    ->state(fn (Achievement $record): string => self::texts()->name($record, AchievementTexts::SOURCE_LANGUAGE)),
                TextColumn::make('key')
                    ->label('Clé')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('category')
                    ->label('Catégorie')
                    ->sortable(),
                TextColumn::make('progress_scope')
                    ->label('Progression')
                    ->sortable(),
                TextColumn::make('levels_count')
                    ->label('Paliers')
                    ->counts('levels')
                    ->sortable(),
                IconColumn::make('is_active')
                    ->label('Actif')
                    ->boolean()
                    ->sortable(),
                TextColumn::make('created_at')
                    ->label('Créé le')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')
                    ->label('Modifié le')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('category')
                    ->label('Catégorie')
                    ->options(AchievementCategory::class),
                SelectFilter::make('progress_scope')
                    ->label('Progression')
                    ->options(AchievementProgressScope::class),
                TernaryFilter::make('is_active')
                    ->label('Actif'),
            ])
            ->headerActions([
                CreateAction::make(),
            ])
            ->recordActions([
                // (a transaction: no skin linked without its gifts when the save fails)
                EditAction::make()
                    ->databaseTransaction()
                    ->before(function (Achievement $record): void {
                        $this->skinsBefore = $record->levels()->pluck('skin', 'id')->all();
                    })
                    ->after(fn (Achievement $record) => $this->giveNewSkins($record)),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    // the catalogue; the skin of the level stays a choice once withdrawn from it, so that the rest can be saved
    private static function skinOptions(?AchievementLevel $level): array
    {
        $names = SkinService::adminNames();

        return $names + ($level?->skin === null ? [] : [$level->skin => "{$level->skin} (hors catalogue)"]);
    }

    // how many players receive the skin of this level of the form once it is saved: none when the skin did not change (a
    // level whose number changes gives nothing by itself)
    private function receivers(?AchievementLevel $level, Get $get): int
    {
        $achievement = $this->getMountedAction()?->getRecord();
        $skin = $get('skin');
        $number = filter_var($get('level'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 2 ** 31 - 1]]);
        if (!$achievement instanceof Achievement || !$skin || $skin === $level?->skin || !$number) {
            return 0;
        }

        $saved = $level === null ? new AchievementLevel(['achievement_id' => $achievement->id]) : clone $level;
        $saved->level = $number;

        return app(SkinService::class)->receivers($saved, $skin)->count();
    }

    // the levels whose skin the form just changed, or created with one
    private function giveNewSkins(Achievement $achievement): void
    {
        foreach ($achievement->levels()->whereNotNull('skin')->get() as $level) {
            if ($level->skin === ($this->skinsBefore[$level->id] ?? null)) {
                continue;
            }
            $players = app(SkinService::class)->receivers($level, $level->skin)->count();
            if ($players === 0) {
                continue;
            }

            GiveLevelSkin::dispatch($level->id, $level->skin)->afterCommit();
            Notification::make()
                ->title('« '.SkinService::adminName($level->skin).' » : '.self::playersText($players, 'va', 'vont').' le recevoir.')
                ->body('Les dons se font en arrière-plan, en quelques instants.')
                ->success()
                ->send();
        }
    }

    private static function texts(): AchievementTexts
    {
        return app(AchievementTexts::class);
    }

    private static function playersText(int $players, string $one, string $many): string
    {
        return $players === 1 ? "1 joueur {$one}" : "{$players} joueurs {$many}";
    }
}
