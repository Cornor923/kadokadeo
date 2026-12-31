<?php

namespace App\Filament\Resources\Clans\Pages;

use App\Exceptions\ClanException;
use App\Filament\Resources\Clans\ClanResource;
use App\Models\User;
use App\Services\ClanService;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;

// a clan created by the admin: free, its leader a player without a clan (ClanService::createByAdmin)
class CreateClan extends CreateRecord
{
    protected static string $resource = ClanResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        try {
            return app(ClanService::class)->createByAdmin(
                User::query()->findOrFail($data['leader_id']),
                $data['name'],
                $data['description'] ?? null,
                (bool) ($data['is_recruiting'] ?? true),
            );
        } catch (ClanException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
            throw (new Halt())->rollBackDatabaseTransaction();
        }
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('edit', ['record' => $this->getRecord()]);
    }
}
