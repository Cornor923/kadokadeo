<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

/**
 * @property-read int $attempt withAttempts
 * @property-read int $attempts withAttempts
 */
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
        // withAttempts
        'attempt' => 'integer',
        'attempts' => 'integer',
    ];

    // the attempts of a mission: the missions of the clan of the same number in the period (failed, replaced, then the
    // last one), numbered in the order they were made; `attempt` its own, `attempts` how many, the mission in progress
    // included
    public function scopeWithAttempts(Builder $query): void
    {
        if ($query->getQuery()->columns === null) {
            $query->select('clan_missions.*');
        }
        $sameNumber = fn () => DB::table('clan_missions', 'same_number')
            ->selectRaw('count(*)')
            ->whereColumn('same_number.clan_id', 'clan_missions.clan_id')
            ->whereColumn('same_number.period_id', 'clan_missions.period_id')
            ->whereColumn('same_number.number', 'clan_missions.number');
        $query->addSelect([
            'attempt' => $sameNumber()->whereColumn('same_number.id', '<=', 'clan_missions.id'),
            'attempts' => $sameNumber(),
        ]);
    }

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
