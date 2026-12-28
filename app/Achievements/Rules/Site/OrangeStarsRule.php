<?php

namespace App\Achievements\Rules\Site;

class OrangeStarsRule extends StarsRule
{
    protected const STAR = 1;

    public function achievementKey(): string
    {
        return 'orange_stars';
    }
}
