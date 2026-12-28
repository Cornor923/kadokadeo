<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

// what became of a publication of the catalogue of the achievements (App\Services\CatalogPublisher)
enum CatalogResult: string implements HasColor, HasLabel
{
    case PUBLISHED = 'published';
    // the one Eternaltwin already has: not sent
    case UNCHANGED = 'unchanged';
    case DISABLED = 'disabled';
    case ACHIEVEMENTS_DISABLED = 'achievements_disabled';
    // not sent: an empty catalogue would take everything out
    case EMPTY = 'empty';
    // not sent: more stats or goals than Eternaltwin accepts
    case TOO_LARGE = 'too_large';
    // nothing changed at Eternaltwin: it refuses the whole catalogue
    case REFUSED = 'refused';
    case UNREACHABLE = 'unreachable';

    public function isFailure(): bool
    {
        return in_array($this, [self::TOO_LARGE, self::REFUSED, self::UNREACHABLE], true);
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::PUBLISHED => 'Publié',
            self::UNCHANGED => 'Inchangé, rien à envoyer',
            self::DISABLED => 'Non envoyé : la publication est désactivée',
            self::ACHIEVEMENTS_DISABLED => 'Non envoyé : les succès sont désactivés',
            self::EMPTY => 'Non envoyé : le catalogue est vide',
            self::TOO_LARGE => 'Non envoyé : le catalogue dépasse les limites d\'Eternaltwin',
            self::REFUSED => 'Refusé par Eternaltwin',
            self::UNREACHABLE => 'Eternaltwin ne répond pas',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::PUBLISHED, self::UNCHANGED => 'success',
            self::DISABLED, self::ACHIEVEMENTS_DISABLED, self::EMPTY => 'warning',
            self::TOO_LARGE, self::REFUSED, self::UNREACHABLE => 'danger',
        };
    }
}
