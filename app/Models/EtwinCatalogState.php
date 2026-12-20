<?php

namespace App\Models;

use App\Enums\CatalogResult;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * The last sending of the catalogue of the achievements to Eternaltwin, and the last catalogue it accepted: one row, written by
 * App\Services\CatalogPublisher.
 *
 * @property ?Carbon $attempted_at
 * @property ?CatalogResult $result
 * @property int $stats_count
 * @property int $goals_count
 * @property ?string $error
 * @property ?list<string> $details
 * @property ?Carbon $accepted_at
 * @property ?string $accepted_channel
 * @property ?string $accepted_hash
 * @property ?list<string> $accepted_keys
 */
class EtwinCatalogState extends Model
{
    public $timestamps = false;

    protected $fillable = ['id', 'attempted_at', 'result', 'stats_count', 'goals_count', 'error', 'details', 'accepted_at', 'accepted_channel', 'accepted_hash', 'accepted_keys'];

    protected $casts = [
        'attempted_at' => 'datetime',
        'result' => CatalogResult::class,
        'stats_count' => 'integer',
        'goals_count' => 'integer',
        'details' => 'array',
        'accepted_at' => 'datetime',
        'accepted_keys' => 'array',
    ];

    public static function current(): self
    {
        return self::query()->firstOrNew(['id' => 1]);
    }
}
