<?php

namespace App\Filament\Resources\Runs;

use App\Models\Run;
use App\Services\RunOutcome;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;

// what the admin changes in the outcome of a run, through App\Services\RunOutcome: deleted (or restored), marked cheated
// (or cleared), it takes back (or gives back) its contract points, its stars, its achievements and, taken back only, its
// effect on the clan. Its score and its cheat flag are not edited by hand
class RunOutcomeActions
{
    public static function markCheated(): Action
    {
        return Action::make('markCheated')
            ->label('Marquer trichée')
            ->icon(Heroicon::OutlinedShieldExclamation)
            ->color('danger')
            ->visible(fn (Run $record) => !$record->is_cheat && $record->completed_at !== null)
            ->requiresConfirmation()
            ->modalHeading('Marquer la partie comme trichée')
            ->modalDescription('La partie sort des classements : ses points de contrat, ses étoiles, ce qu\'elle a apporté aux succès et au clan sont repris.')
            ->modalSubmitActionLabel('Marquer trichée')
            ->action(function (Run $record, RunOutcome $outcome): void {
                $outcome->markCheated($record);
                Notification::make()->title('Partie marquée comme trichée.')->success()->send();
            });
    }

    public static function clearCheat(): Action
    {
        return Action::make('clearCheat')
            ->label('Lever la triche')
            ->icon(Heroicon::OutlinedShieldCheck)
            ->color('warning')
            ->visible(fn (Run $record) => $record->is_cheat)
            ->requiresConfirmation()
            ->modalHeading('Lever la triche')
            ->modalDescription('La partie revient dans les classements, avec ses points de contrat, ses étoiles et ses succès. Ce qu\'elle avait apporté au clan n\'est pas rendu.')
            ->modalSubmitActionLabel('Lever la triche')
            ->action(function (Run $record, RunOutcome $outcome): void {
                $outcome->clearCheat($record);
                Notification::make()->title('Triche levée.')->success()->send();
            });
    }

    public static function delete(): DeleteAction
    {
        return DeleteAction::make()
            ->modalDescription('La partie sort des classements (restaurable), ses points de contrat, ce qu\'elle a apporté aux succès et au clan sont repris et les étoiles du joueur recalculées sans elle.')
            ->using(fn (Run $record, RunOutcome $outcome) => $outcome->delete($record));
    }

    public static function forceDelete(): ForceDeleteAction
    {
        return ForceDeleteAction::make()
            ->modalDescription('La partie est supprimée définitivement, ses points de contrat, ce qu\'elle a apporté aux succès et au clan repris et les étoiles du joueur recalculées sans elle.')
            ->using(fn (Run $record, RunOutcome $outcome) => $outcome->delete($record, force: true));
    }

    public static function restore(): RestoreAction
    {
        return RestoreAction::make()
            ->modalDescription('La partie revient dans les classements, avec ses étoiles, ses succès et les points de contrat repris à sa suppression (pas ce qu\'elle avait apporté au clan).')
            ->using(fn (Run $record, RunOutcome $outcome) => $outcome->restore($record));
    }

    // the actions of a row
    public static function recordActions(): array
    {
        return [self::markCheated(), self::clearCheat(), self::delete(), self::forceDelete(), self::restore()];
    }

    public static function bulkActions(): array
    {
        return [
            DeleteBulkAction::make()
                ->modalDescription('Les parties sortent des classements (restaurables), leurs points de contrat, ce qu\'elles ont apporté aux succès et au clan sont repris et les étoiles des joueurs recalculées sans elles.')
                ->using(fn (iterable $records, RunOutcome $outcome) => collect($records)
                    ->reject(fn (Run $run) => $run->trashed())
                    ->each(fn (Run $run) => $outcome->delete($run))),
            ForceDeleteBulkAction::make()
                ->modalDescription('Les parties sont supprimées définitivement, leurs points de contrat, ce qu\'elles ont apporté aux succès et au clan repris et les étoiles des joueurs recalculées sans elles.')
                ->using(fn (iterable $records, RunOutcome $outcome) => collect($records)
                    ->each(fn (Run $run) => $outcome->delete($run, force: true))),
            RestoreBulkAction::make()
                ->modalDescription('Les parties reviennent dans les classements, avec leurs étoiles, leurs succès et les points de contrat repris à leur suppression (pas ce qu\'elles avaient apporté au clan).')
                ->using(fn (iterable $records, RunOutcome $outcome) => collect($records)
                    ->each(fn (Run $run) => $outcome->restore($run))),
        ];
    }
}
