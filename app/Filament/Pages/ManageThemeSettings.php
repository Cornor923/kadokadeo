<?php

namespace App\Filament\Pages;

use App\Filament\Clusters\ShopCluster;
use App\Settings\SiteSettings;
use BackedEnum;
use Filament\Forms\Components\TextInput;
use Filament\Pages\SettingsPage;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

// the sale of the themes of the site: one price by theme of the catalogue (config kado.themes), "base" is free
class ManageThemeSettings extends SettingsPage
{
    protected static string $settings = SiteSettings::class;

    protected static ?string $cluster = ShopCluster::class;

    protected static ?int $navigationSort = 1;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPaintBrush;

    protected static ?string $slug = 'themes';

    protected static ?string $navigationLabel = 'Thèmes';

    protected static ?string $title = 'Thèmes du site';

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Thèmes')
                    ->description('Prix des thèmes du site, achetés une fois avec des points Kado.')
                    ->columns(3)
                    ->columnSpanFull()
                    ->schema(collect(config('kado.themes'))->except('base')->map(fn (array $theme, string $key) => TextInput::make("theme_prices.{$key}")
                        ->label($theme['name'])
                        ->numeric()
                        ->integer()
                        ->minValue(0)
                        ->required()
                        ->suffix('points Kado'))->values()->all()),
            ]);
    }
}
