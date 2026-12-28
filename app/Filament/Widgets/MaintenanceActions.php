<?php

namespace App\Filament\Widgets;

use Filament\Notifications\Notification;
use Filament\Widgets\Widget;
use Illuminate\Support\Facades\Artisan;
use Throwable;

class MaintenanceActions extends Widget
{
    protected string $view = 'filament.widgets.maintenance-actions';

    protected int|string|array $columnSpan = 'full';

    protected static ?int $sort = 3;

    public function resetScores(): void
    {
        try {
            Artisan::call('kado:reset-scores');

            Notification::make()
                ->title('Scores réinitialisés.')
                ->success()
                ->send();
        } catch (Throwable $exception) {
            report($exception);

            Notification::make()
                ->title('Impossible de réinitialiser les scores.')
                ->body('Consultez les logs pour plus de détails, puis réessayez.')
                ->danger()
                ->send();
        }
    }

    public function prepareNewPeriod(): void
    {
        try {
            Artisan::call('kado:prepare-new-period');

            Notification::make()
                ->title('Nouvelle période préparée.')
                ->success()
                ->send();
        } catch (Throwable $exception) {
            report($exception);

            Notification::make()
                ->title('Impossible de préparer une nouvelle période.')
                ->body('Une période est peut-être déjà en cours.')
                ->danger()
                ->send();
        }
    }

    // everybody back in the beginner league with 0 Kado points (kado:reset-leagues-and-points)
    public function resetLeaguesAndPoints(): void
    {
        try {
            if (Artisan::call('kado:reset-leagues-and-points') !== 0) {
                Notification::make()
                    ->title('Réinitialisation refusée.')
                    ->body('Une clôture de période est en cours ou n’est pas terminée, ou aucune période n’est ouverte. Réessayez une fois la clôture faite (elle passe toutes les heures).')
                    ->danger()
                    ->send();

                return;
            }

            Notification::make()
                ->title('Ligues et points Kado réinitialisés.')
                ->success()
                ->send();
        } catch (Throwable $exception) {
            report($exception);

            Notification::make()
                ->title('Impossible de réinitialiser les ligues et les points Kado.')
                ->body('Consultez les logs pour plus de détails, puis réessayez.')
                ->danger()
                ->send();
        }
    }
}
