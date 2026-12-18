<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// the stars of a player in a closed period and the Kado points they brought (App\Services\StarRewardService)
class StarRewardResult extends Model
{
    protected $fillable = [
        'period_id',
        'user_id',
        'green_stars',
        'orange_stars',
        'red_stars',
        'purple_stars',
        'kado_points',
        'user_point_id',
    ];

    protected $casts = [
        'green_stars' => 'integer',
        'orange_stars' => 'integer',
        'red_stars' => 'integer',
        'purple_stars' => 'integer',
        'kado_points' => 'integer',
    ];

    public function period()
    {
        return $this->belongsTo(Period::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function userPoint()
    {
        return $this->belongsTo(UserPoint::class);
    }
}
