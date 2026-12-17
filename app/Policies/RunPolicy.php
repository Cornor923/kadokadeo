<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class RunPolicy
{
    use HandlesAuthorization;

    public function view(User $user, $run)
    {
        if (!$run->has_replay) {
            return $this->deny('No replay for this run');
        }

        if ($run->isHiddenDailyFor($user)) {
            return $this->deny('The replays of the daily game are shown the next day');
        }

        return $this->allow();
    }
}
