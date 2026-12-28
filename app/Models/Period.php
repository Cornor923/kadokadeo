<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Period extends Model
{
    use HasFactory;

    public const DAYS_PER_PERIOD = 13;

    public $timestamps = false;

    protected $fillable = ['start_at', 'end_at', 'closed_steps'];

    protected $casts = [
        'start_at' => 'datetime',
        'end_at' => 'datetime',
        // App\Services\PeriodClosure
        'closed_steps' => 'array',
    ];

    public function scopeCurrent($query)
    {
        return $query->where('start_at', '<', now())->where('end_at', '>', now())->orderBy('end_at');
    }

    // the period after this moment: from the Monday of its week (today on a Monday) to the Sunday of the next week, but
    // never before the end of $after (a period whose end was moved: their days would be counted by both closes)
    public static function boundsFrom(CarbonInterface $moment, ?self $after = null): array
    {
        $start = $moment->isMonday() ? $moment->copy()->startOfDay() : $moment->copy()->previous(CarbonInterface::MONDAY)->startOfDay();
        $end = $start->copy()->addDays(self::DAYS_PER_PERIOD)->endOfDay();
        if ($after && $start->lte($after->end_at)) {
            $start = $after->end_at->copy()->addSecond();
        }

        return [$start, $end];
    }

    // its end is past: its leaderboards are final, its close is due (PeriodClosure)
    public function isOver(): bool
    {
        return $this->end_at->isPast();
    }

    public function runs()
    {
        return $this->hasMany(Run::class);
    }

    public function leagueMemberships()
    {
        return $this->hasMany(LeagueMembership::class);
    }

    public function leaguePromotions()
    {
        return $this->hasMany(LeaguePromotion::class);
    }

    public function poidsPlumeResults()
    {
        return $this->hasMany(PoidsPlumeResult::class);
    }

    /** @return HasMany<DailyRankingResult, $this> */
    public function dailyRankingResults(): HasMany
    {
        return $this->hasMany(DailyRankingResult::class);
    }
}
