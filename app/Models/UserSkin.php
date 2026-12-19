<?php

namespace App\Models;

use App\Enums\SkinOrigin;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// one origin of a skin of the name of a player (App\Services\SkinService, its only writer)
class UserSkin extends Model
{
    protected $fillable = ['user_id', 'skin', 'origin', 'source_id'];

    protected $attributes = [
        'source_id' => 0,
    ];

    protected $casts = [
        'origin' => SkinOrigin::class,
        'source_id' => 'integer',
        'revoked_at' => 'datetime',
    ];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> who gave it, to read for SkinOrigin::ADMIN only (source_id) */
    public function admin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'source_id');
    }

    /** @return BelongsTo<AchievementLevel, $this> what gave it, to read for SkinOrigin::ACHIEVEMENT only (source_id) */
    public function achievementLevel(): BelongsTo
    {
        return $this->belongsTo(AchievementLevel::class, 'source_id');
    }
}
