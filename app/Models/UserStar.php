<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UserStar extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'period_id',
        'green_stars',
        'orange_stars',
        'red_stars',
        'purple_stars',
    ];

    protected $casts = [
        'green_stars' => 'integer',
        'orange_stars' => 'integer',
        'red_stars' => 'integer',
        'purple_stars' => 'integer',
    ];

    /**
     * The games of the period by their best star: the counters are cumulated (a red star also counts a green and an
     * orange one, RunOutcome::grantStars), so each colour gives here the games whose best star is that colour, and
     * the colours add up to the games with a star (as the bar of stars at the top of the site).
     *
     * @return array{green: int, orange: int, red: int, purple: int}
     */
    public function byBestStar(): array
    {
        return [
            'green' => $this->green_stars - $this->orange_stars,
            'orange' => $this->orange_stars - $this->red_stars,
            'red' => $this->red_stars - $this->purple_stars,
            'purple' => $this->purple_stars,
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function period()
    {
        return $this->belongsTo(Period::class);
    }
}
