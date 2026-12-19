<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

// why the Kado points of a player changed (user_points.reason, App\Services\KadoLedger): the strings of the rows
// already written, kept as they are. Not cast on App\Models\UserPoint: older rows may hold other reasons
enum KadoPointReason: string implements HasLabel
{
    // a run that beat its contract (its source: the run)
    case CONTRACT_COMPLETED = 'contract completed';
    // the contract points of a run found cheated, deleted, or given back once restored (source: the run)
    case CHEATED_RUN = 'cheated run';
    case DELETED_RUN = 'deleted run';
    case RESTORED_RUN = 'restored run';
    // a star won on a game in a period, or lost again with the run that gave it (source: the star, RunOutcome)
    case STAR_REWARD = 'star reward';
    case STAR_REWARD_TAKEN_BACK = 'star reward taken back';
    // a level of an achievement reached, or lost again (source: the level)
    case ACHIEVEMENT = 'achievement';
    case ACHIEVEMENT_TAKEN_BACK = 'achievement taken back';
    // the rewards of the close of a period
    case LEAGUE_PROMOTION = 'league promotion';
    case POIDS_PLUME_JACKPOT = 'poids plume jackpot';
    case POIDS_PLUME_SHARED_POOL = 'poids plume shared pool';
    case CLAN_RANKING = 'clan ranking';
    case DAILY_RANKING = 'daily ranking';
    // what a player buys
    case CLAN_CREATION = 'clan creation';
    case CLAN_APPLICATION = 'clan application';
    case CLAN_APPLICATION_REFUND = 'clan application refund';
    case CLAN_GAMES_PURCHASE = 'clan games purchase';
    case THEME_PURCHASE = 'theme purchase';
    case SKIN_PURCHASE = 'skin purchase';
    // given or taken back by an admin (source: the admin)
    case ADMIN_ADJUSTMENT = 'admin adjustment';

    public function getLabel(): string
    {
        return match ($this) {
            self::CONTRACT_COMPLETED => 'Contrat rempli',
            self::CHEATED_RUN => 'Partie trichée',
            self::DELETED_RUN => 'Partie supprimée',
            self::RESTORED_RUN => 'Partie restaurée',
            self::STAR_REWARD => 'Étoile gagnée',
            self::STAR_REWARD_TAKEN_BACK => 'Étoile retirée',
            self::ACHIEVEMENT => 'Succès',
            self::ACHIEVEMENT_TAKEN_BACK => 'Succès retiré',
            self::LEAGUE_PROMOTION => 'Promotion de ligue',
            self::POIDS_PLUME_JACKPOT => 'Jackpot poids plume',
            self::POIDS_PLUME_SHARED_POOL => 'Cagnotte partagée poids plume',
            self::CLAN_RANKING => 'Classement de clan',
            self::DAILY_RANKING => 'Classement journalier',
            self::CLAN_CREATION => 'Création de clan',
            self::CLAN_APPLICATION => 'Candidature de clan',
            self::CLAN_APPLICATION_REFUND => 'Remboursement candidature',
            self::CLAN_GAMES_PURCHASE => 'Achat de parties de clan',
            self::THEME_PURCHASE => 'Achat de thème',
            self::SKIN_PURCHASE => 'Achat de skin de pseudo',
            self::ADMIN_ADJUSTMENT => 'Ajustement admin',
        };
    }

    // paid once by source: a second credit of this reason for the same source gives nothing (an achievement level
    // lost then reached again, a run deleted then restored, are paid again)
    public function isOnce(): bool
    {
        return match ($this) {
            self::CONTRACT_COMPLETED,
            self::LEAGUE_PROMOTION,
            self::POIDS_PLUME_JACKPOT,
            self::POIDS_PLUME_SHARED_POOL,
            self::CLAN_RANKING,
            self::DAILY_RANKING,
            self::CLAN_APPLICATION_REFUND => true,
            default => false,
        };
    }
}
