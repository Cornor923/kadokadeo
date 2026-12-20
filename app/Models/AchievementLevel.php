<?php

namespace App\Models;

use App\Support\AchievementTexts;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AchievementLevel extends Model
{
    use HasFactory;

    protected $fillable = ['achievement_id', 'level', 'target', 'reward', 'skin'];

    /** @return BelongsTo<Achievement, $this> */
    public function achievement(): BelongsTo
    {
        return $this->belongsTo(Achievement::class);
    }

    // its texts in the language of the request (App\Support\AchievementTexts: no column holds them)
    public function getTitleAttribute(): string
    {
        return app(AchievementTexts::class)->title($this);
    }

    public function getDescriptionAttribute(): string
    {
        return app(AchievementTexts::class)->description($this);
    }

    // (an achievement without a game: the folder site)
    public function getIconAttribute(): ?string
    {
        $achievement = $this->achievement;
        if ($achievement === null) {
            return null;
        }

        return url('/gfx/achievements/levels/'.($achievement->game->game_key ?? 'site').'/'.$achievement->key.'-'.$this->level.'.png');
    }
}
