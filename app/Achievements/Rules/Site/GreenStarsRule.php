<?php

namespace App\Achievements\Rules\Site;

class GreenStarsRule extends StarsRule
{
    protected const STAR = 0;

    public function achievementKey(): string
    {
        return 'green_stars';
    }
}
