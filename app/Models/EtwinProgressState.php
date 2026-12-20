<?php

namespace App\Models;

use App\Enums\ProgressResult;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Where the sending of the progress of the players to Eternaltwin is, and what became of it: one row, written by
 * App\Services\ProgressSender.
 *
 * @property ?string $channel
 * @property ?list<string> $imported_keys
 * @property ?Carbon $read_until
 * @property ?Carbon $catalog_accepted_at
 * @property ?Carbon $attempted_at
 * @property ?ProgressResult $result
 * @property ?Carbon $sent_at
 * @property int $sent_count
 * @property int $unknown_count
 * @property int $erased_count
 * @property ?Carbon $all_sent_at
 * @property ?Carbon $failed_at
 * @property ?string $error
 * @property ?list<string> $details
 */
class EtwinProgressState extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $casts = [
        'imported_keys' => 'array',
        'read_until' => 'datetime',
        'catalog_accepted_at' => 'datetime',
        'attempted_at' => 'datetime',
        'result' => ProgressResult::class,
        'sent_at' => 'datetime',
        'sent_count' => 'integer',
        'unknown_count' => 'integer',
        'erased_count' => 'integer',
        'all_sent_at' => 'datetime',
        'failed_at' => 'datetime',
        'details' => 'array',
    ];

    public static function current(): self
    {
        return self::query()->firstOrNew(['id' => 1]);
    }
}
