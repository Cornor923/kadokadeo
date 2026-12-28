<?php

namespace App\Enums;

enum ClanClosedReason: string
{
    case ATTACKS_CLOSED = 'attacks_closed';
    case NO_LONGER_MEMBER = 'no_longer_member';
    case MAX_ATTACKS = 'max_attacks';
    case ATTACK_OVER = 'attack_over';
    case MISSION_OVER = 'mission_over';
    case STEP_DONE = 'step_done';

    public function label(): string
    {
        return match ($this) {
            self::ATTACKS_CLOSED => __('server.clans.war.attacks_closed'),
            self::NO_LONGER_MEMBER => __('server.clans.no_longer_member'),
            self::MAX_ATTACKS => __('server.clans.war.max_attacks'),
            self::ATTACK_OVER => __('server.clans.war.attack_over'),
            self::MISSION_OVER => __('server.clans.missions.over'),
            self::STEP_DONE => __('server.clans.missions.step_done'),
        };
    }
}
