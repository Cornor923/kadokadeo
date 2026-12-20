<?php

namespace App\Enums;

// what Eternaltwin did of the last values of a player (App\Models\EtwinPlayerProgress)
enum EtwinProgressStatus: string
{
    // sent without an answer yet: sent again at the next pass
    case PENDING = 'pending';
    case ACCEPTED = 'accepted';
    // never signed in on this channel, or withdrew their consent: sent again when their progress changes, and every night
    case UNKNOWN = 'unknown';
    // the whole call was refused: sent again when their progress or the catalogue changes, and every night
    case REFUSED = 'refused';
    // a level lost, a ban: to erase, until Eternaltwin answers
    case TO_ERASE = 'to_erase';
    // nothing left there: to send again, unless banned
    case ERASED = 'erased';
}
