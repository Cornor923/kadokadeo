<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

// what became of a pass of App\Services\ProgressSender
enum ProgressResult: string implements HasColor, HasLabel
{
    case SENT = 'sent';
    // Eternaltwin has everything: nothing sent
    case UNCHANGED = 'unchanged';
    case DISABLED = 'disabled';
    case ACHIEVEMENTS_DISABLED = 'achievements_disabled';
    // not sent: Eternaltwin refuses the values of what is in no catalogue
    case NO_CATALOG = 'no_catalog';
    // another pass is running
    case BUSY = 'busy';
    case REFUSED = 'refused';
    case UNREACHABLE = 'unreachable';

    public function isFailure(): bool
    {
        return in_array($this, [self::REFUSED, self::UNREACHABLE], true);
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::SENT => 'Envoyé',
            self::UNCHANGED => 'Rien de nouveau à envoyer',
            self::DISABLED => 'Non envoyé : l\'envoi est désactivé',
            self::ACHIEVEMENTS_DISABLED => 'Non envoyé : les succès sont désactivés',
            self::NO_CATALOG => 'Non envoyé : Eternaltwin n\'a accepté aucun catalogue',
            self::BUSY => 'Un envoi est déjà en cours',
            self::REFUSED => 'Refusé par Eternaltwin',
            self::UNREACHABLE => 'Eternaltwin ne répond pas',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::SENT, self::UNCHANGED => 'success',
            self::DISABLED, self::ACHIEVEMENTS_DISABLED, self::NO_CATALOG, self::BUSY => 'warning',
            self::REFUSED, self::UNREACHABLE => 'danger',
        };
    }
}
