<?php

namespace App\Filament\Pages;

use App\Filament\Clusters\AchievementsCluster;
use App\Models\Achievement;
use App\Models\AchievementLevel;
use App\Services\SkinService;
use App\Settings\SiteSettings;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\SettingsPage;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Throwable;

// the achievements turned on or off, and their seeder
class ManageAchievementSettings extends SettingsPage
{
    protected static string $settings = SiteSettings::class;

    protected static ?string $cluster = AchievementsCluster::class;

    protected static ?int $navigationSort = 1;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static ?string $slug = 'settings';

    protected static ?string $navigationLabel = 'Paramètres';

    protected static ?string $title = 'Paramètres des succès';

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Activation')
                    ->columnSpanFull()
                    ->schema([
                        Toggle::make('achievements_enabled')
                            ->label('Activer les succès')
                            ->helperText('Désactivés : aucune progression n\'est calculée, rien n\'est affiché aux joueurs ni envoyé à Eternaltwin (l\'administration des succès reste accessible).'),
                    ]),
            ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('sync')
                ->label('Mettre à jour les succès')
                ->icon(Heroicon::OutlinedArrowPath)
                ->color('info')
                ->requiresConfirmation()
                ->modalDescription('Les succès manquants sont ajoutés, les objectifs et les récompenses reprennent leurs valeurs d\'origine, même s\'ils ont été modifiés ici. La progression des joueurs ne change pas.')
                ->modalSubmitActionLabel('Mettre à jour')
                ->action(fn () => $this->run($this->sync(...), 'Succès mis à jour.', 'Impossible de mettre à jour les succès.')),
            Action::make('recreate')
                ->label('Supprimer et recréer les succès')
                ->icon(Heroicon::OutlinedTrash)
                ->color('danger')
                ->requiresConfirmation()
                ->modalDescription('Tous les succès et toute la progression des joueurs seront supprimés, puis les succès recréés à zéro : les récompenses déjà payées seront payées une seconde fois. Pour mettre à jour les succès, utilisez « Mettre à jour les succès ».')
                ->modalSubmitActionLabel('Supprimer et recréer')
                ->action(fn () => $this->run($this->recreate(...), 'Succès supprimés et recréés.', 'Impossible de supprimer les succès.')),
        ];
    }

    private function sync(): void
    {
        Artisan::call('db:seed', ['--force' => true, '--class' => 'AchievementsSeeder']);
    }

    private function recreate(): void
    {
        // (all or nothing: a seeder that fails leaves the achievements there)
        DB::transaction(function () {
            $levels = fn () => AchievementLevel::query()->with('achievement')->get()
                ->keyBy(fn (AchievementLevel $level) => "{$level->achievement->game_id} {$level->achievement->key} {$level->level}");
            $before = $levels();
            Achievement::query()->delete();
            $this->sync();
            // the skins of the levels stay the ones the admins chose (the seeder gives the ones of the start)
            $newIds = [];
            foreach ($levels() as $key => $level) {
                if (!$before->has($key)) {
                    continue;
                }
                $newIds[$before[$key]->id] = $level->id;
                if ($before[$key]->skin !== $level->skin) {
                    $level->update(['skin' => $before[$key]->skin]);
                }
            }
            app(SkinService::class)->moveLevels($newIds);
        });
    }

    private function run(Closure $task, string $done, string $failed): void
    {
        try {
            $task();
        } catch (Throwable $exception) {
            report($exception);
            Notification::make()
                ->title($failed)
                ->body('Consultez les logs pour plus de détails, puis réessayez.')
                ->danger()
                ->send();

            return;
        }

        Notification::make()->title($done)->success()->send();
    }
}
