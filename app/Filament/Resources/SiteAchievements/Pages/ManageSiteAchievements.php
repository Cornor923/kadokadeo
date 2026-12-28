<?php

namespace App\Filament\Resources\SiteAchievements\Pages;

use App\Filament\Concerns\ManagesAchievements;
use App\Filament\Resources\SiteAchievements\SiteAchievementResource;
use Filament\Resources\Pages\ManageRecords;

class ManageSiteAchievements extends ManageRecords
{
    use ManagesAchievements;

    protected static string $resource = SiteAchievementResource::class;

    protected static ?string $title = 'Succès du site';
}
