<?php

namespace App\Filament\Pages;

use App\Filament\Clusters\ShopCluster;
use App\Services\SkinService;
use App\Settings\SkinSettings;
use BackedEnum;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Pages\SettingsPage;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

// the sale of the skins of the names: one price and one switch by skin of the catalogue (config kado.skins)
class ManageSkinSettings extends SettingsPage
{
    protected static string $settings = SkinSettings::class;

    protected static ?string $cluster = ShopCluster::class;

    protected static ?int $navigationSort = 2;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSwatch;

    protected static ?string $slug = 'skins';

    protected static ?string $navigationLabel = 'Skins de pseudo';

    protected static ?string $title = 'Skins de pseudo';

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Skins de pseudo')
                    ->columnSpanFull()
                    ->schema([
                        Toggle::make('enabled')
                            ->label('Activer les skins de pseudo')
                            ->helperText('Désactivés : les joueurs ne peuvent plus en voir, en acheter ni en choisir. Les dons des admins et des succès sont quand même enregistrés, sans notification, et chacun retrouve ses skins à la réactivation.'),
                    ]),
                Section::make('Vente')
                    ->description('Un skin se paie une fois, avec des points Kado. Un skin qui n\'est pas en vente ne s\'obtient que par un don d\'un admin (sur la fiche du joueur) ou par un succès ; ceux qui l\'ont déjà le gardent. Attention : un skin en vente à 0 point est gratuit pour tous.')
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema(collect(SkinService::adminNames())->map(fn (string $name, string $key) => Fieldset::make($name)
                        ->columns(2)
                        ->schema([
                            TextInput::make("prices.{$key}")
                                ->label('Prix')
                                ->integer()
                                ->minValue(0)
                                ->required()
                                ->suffix('points Kado'),
                            Toggle::make("for_sale.{$key}")
                                ->label('En vente')
                                ->inline(false),
                        ]))->values()->all()),
            ]);
    }

    // a skin added to the catalogue since the last save: its default price, not for sale
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $settings = app(SkinSettings::class);
        foreach (array_keys(config('kado.skins')) as $skin) {
            $data['prices'][$skin] = $settings->price($skin);
            $data['for_sale'][$skin] = $settings->isForSale($skin);
        }

        return $data;
    }

    // the skins withdrawn from the catalogue are not in the form: they keep their price, for the day they come back
    protected function mutateFormDataBeforeSave(array $data): array
    {
        $settings = app(SkinSettings::class);
        $data['prices'] = array_map(intval(...), $data['prices'] ?? []) + $settings->prices;
        $data['for_sale'] = ($data['for_sale'] ?? []) + $settings->for_sale;

        return $data;
    }
}
