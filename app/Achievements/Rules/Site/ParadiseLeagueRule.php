<?php

namespace App\Achievements\Rules\Site;

use App\Achievements\Events\LeagueChanged;
use App\Achievements\SiteRule;
use App\Models\League;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

// the games where the player was promoted to the Paradise league: never lost, even if the run of the promotion is found
// cheated (the league is not taken back either)
class ParadiseLeagueRule extends SiteRule
{
    private const LEVEL = 5;

    public function achievementKey(): string
    {
        return 'paradise_league';
    }

    public function history(): Builder
    {
        return DB::table('league_promotions')->whereIn('to_league_id', League::query()->select('id')->where('level', self::LEVEL));
    }

    public function supports(object $event): bool
    {
        return $event instanceof LeagueChanged && $event->toLeague->level === self::LEVEL;
    }
}
