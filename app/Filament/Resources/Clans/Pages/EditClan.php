<?php

namespace App\Filament\Resources\Clans\Pages;

use App\Exceptions\ClanException;
use App\Filament\Resources\Clans\ClanResource;
use App\Models\Clan;
use App\Models\User;
use App\Services\ClanService;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class EditClan extends EditRecord
{
    protected static string $resource = ClanResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()->label('Dissoudre le clan'),
        ];
    }

    // the leader is not a plain column: given through ClanService::setLeaderByAdmin (the roles of the two players)
    /**
     * @param  Clan  $record
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $leaderId = Arr::pull($data, 'leader_id');

        try {
            DB::transaction(function () use ($record, $data, $leaderId) {
                $record->update($data);
                if ($leaderId !== null && (int) $leaderId !== $record->leader_id) {
                    app(ClanService::class)->setLeaderByAdmin($record, User::query()->findOrFail($leaderId));
                }
            });
        } catch (ClanException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
            throw (new Halt())->rollBackDatabaseTransaction();
        }

        return $record->refresh();
    }
}
