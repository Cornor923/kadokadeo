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

    public function getIconAttribute(): ?string
    {
        $path = $this->iconPath();

        return $path === null ? null : url($path);
    }

    // from public/, whether the file exists or not (an achievement without a game: the folder site)
    public function iconPath(): ?string
    {
        $achievement = $this->achievement;
        if ($achievement === null) {
            return null;
        }

        return 'gfx/achievements/levels/'.($achievement->game->game_key ?? 'site').'/'.$achievement->key.'-'.$this->level.'.png';
    }
}
