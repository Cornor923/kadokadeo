<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** @property-read Model|null $source */
class UserPoint extends Model
{
    protected $guarded = [];

    protected $casts = [
        'delta' => 'integer',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function period()
    {
        return $this->belongsTo(Period::class);
    }

    public function source()
    {
        return $this->morphTo();
    }
}
