<?php

namespace App\Achievements\Rules\Site;

class RedStarsRule extends StarsRule
{
    protected const STAR = 2;

    public function achievementKey(): string
    {
        return 'red_stars';
    }
}
