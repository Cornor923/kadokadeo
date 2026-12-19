<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

// how a player got a skin of his name (user_skins.origin, App\Services\SkinService), with its source (source_id)
enum SkinOrigin: string implements HasLabel
{
    // bought with Kado points (no source: 0)
    case PURCHASE = 'purchase';
    // given by a level of an achievement (source: the level)
    case ACHIEVEMENT = 'achievement';
    // given by an admin (source: the admin)
    case ADMIN = 'admin';

    public function getLabel(): string
    {
        return match ($this) {
            self::PURCHASE => 'Achat',
            self::ACHIEVEMENT => 'Palier de succès',
            self::ADMIN => 'Don d\'un admin',
        };
    }
}
