<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClanMission extends Model
{
    public const ACTIVE = 'active';

    public const COMPLETED = 'completed';

    // not finished in time
    public const FAILED = 'failed';

    // replaced by the "Mission suivante" bonus (a new mission of the same number, no point lost)
    public const SKIPPED = 'skipped';

    protected $fillable = ['clan_id', 'period_id', 'number', 'status', 'points', 'expires_at', 'completed_at', 'double_points'];

    protected $attributes = [
        'double_points' => false,
    ];

    protected $casts = [
        // "Double points": twice the points when it is completed (ClanMissionService::missionReward)
        'double_points' => 'boolean',
        'points' => 'integer',
        'expires_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    /** @return BelongsTo<Clan, $this> */
    public function clan(): BelongsTo
    {
        return $this->belongsTo(Clan::class);
    }

    /** @return BelongsTo<Period, $this> */
    public function period(): BelongsTo
    {
        return $this->belongsTo(Period::class);
    }

    public function steps()
    {
        return $this->hasMany(ClanMissionStep::class)->orderBy('id');
    }

    // the option won with the mission (by chance, App\Settings\ClanSettings::$bonus_chance)
    public function bonus()
    {
        return $this->hasOne(ClanBonus::class);
    }
}
