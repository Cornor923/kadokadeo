<?php

namespace App\Models;

use App\Enums\EtwinProgressStatus;
use Illuminate\Database\Eloquent\Model;

/**
 * What Eternaltwin may hold about the progress of a player, written by App\Services\ProgressSender before each call: a lost
 * answer never hides a level unlocked there.
 *
 * @property int $user_id
 * @property EtwinProgressStatus $status
 * @property array<string, int> $stats
 * @property bool $is_silent
 */
class EtwinPlayerProgress extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $table = 'etwin_player_progress';

    protected $primaryKey = 'user_id';

    protected $fillable = ['user_id', 'status', 'stats', 'is_silent'];

    protected $casts = [
        'status' => EtwinProgressStatus::class,
        'stats' => 'array',
        'is_silent' => 'boolean',
    ];
}
