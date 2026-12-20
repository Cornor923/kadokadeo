<?php

namespace App\Services;

use App\Enums\CatalogResult;
use App\Models\EtwinCatalogState;
use App\Settings\EternaltwinSettings;
use App\Settings\SiteSettings;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Publishes the catalogue of the achievements (AchievementCatalog) to Eternaltwin: every hour by kado:etwin:publish-catalog, or
 * from the admin. What happened is kept in EtwinCatalogState, an Eternaltwin that is down never throws.
 */
class CatalogPublisher
{
    // (Eternaltwin lists everything there is to fix)
    private const MAX_DETAILS = 100;

    public function __construct(
        private readonly AchievementCatalog $catalog,
        private readonly EtwinActivityApi $api,
        private readonly EternaltwinSettings $settings,
        private readonly SiteSettings $siteSettings,
    ) {}

    /** @param  bool  $evenUnchanged  send the catalogue Eternaltwin already accepted again */
    public function publish(bool $evenUnchanged = false): CatalogResult
    {
        if (!$this->settings->catalog_enabled) {
            return CatalogResult::DISABLED;
        }
        if (!$this->siteSettings->achievements_enabled) {
            return $this->finish(CatalogResult::ACHIEVEMENTS_DISABLED, []);
        }

        $stats = $this->catalog->stats();
        if ($stats === []) {
            return $this->finish(CatalogResult::EMPTY, $stats);
        }
        if (count($stats) > AchievementCatalog::MAX_STATS || self::countGoals($stats) > AchievementCatalog::MAX_GOALS) {
            return $this->finish(CatalogResult::TOO_LARGE, $stats);
        }
        $accepted = EtwinCatalogState::current();
        if (!$evenUnchanged && $accepted->accepted_channel === $this->api->channel() && $accepted->accepted_hash === self::hash($stats)) {
            return $this->finish(CatalogResult::UNCHANGED, $stats);
        }

        return $this->send($stats);
    }

    /**
     * The achievements (AchievementCatalog::statKey) of the last catalogue this Eternaltwin accepted: a value for any other one
     * is refused.
     *
     * @return list<string>
     */
    public function acceptedKeys(): array
    {
        $state = EtwinCatalogState::current();

        return $state->accepted_channel === $this->api->channel() ? $state->accepted_keys ?? [] : [];
    }

    /** @param  list<array<string, mixed>>  $stats */
    private function send(array $stats): CatalogResult
    {
        try {
            $response = $this->api->putCatalog($stats);
        } catch (ConnectionException $e) {
            report($e);

            return $this->finish(CatalogResult::UNREACHABLE, $stats, $e->getMessage());
        }
        if ($response->noContent()) {
            return $this->finish(CatalogResult::PUBLISHED, $stats);
        }
        if ($response->serverError()) {
            report(new RuntimeException("Eternaltwin answered HTTP {$response->status()} to the catalogue of the achievements"));

            return $this->finish(CatalogResult::UNREACHABLE, $stats, self::errorOf($response));
        }

        return $this->finish(CatalogResult::REFUSED, $stats, self::errorOf($response), self::detailsOf($response));
    }

    /**
     * @param  list<array<string, mixed>>  $stats
     * @param  list<string>  $details
     */
    private function finish(CatalogResult $result, array $stats, ?string $error = null, array $details = []): CatalogResult
    {
        $state = EtwinCatalogState::current();
        $state->fill([
            'attempted_at' => now(),
            'result' => $result,
            'stats_count' => count($stats),
            'goals_count' => self::countGoals($stats),
            'error' => $error === null ? null : Str::limit($error, 1000),
            'details' => $details,
        ]);
        if ($result === CatalogResult::PUBLISHED) {
            $state->fill([
                'accepted_at' => now(),
                'accepted_channel' => $this->api->channel(),
                'accepted_hash' => self::hash($stats),
                'accepted_keys' => array_column($stats, 'key'),
            ]);
        }
        $state->save();
        // (UNREACHABLE is reported where it happens)
        if ($result === CatalogResult::REFUSED || $result === CatalogResult::TOO_LARGE) {
            Log::warning("The catalogue of the achievements was not published: {$result->value}", $state->only('stats_count', 'goals_count', 'error', 'details'));
        }

        return $result;
    }

    /** @param  list<array<string, mixed>>  $stats */
    private static function hash(array $stats): string
    {
        return hash('sha256', json_encode($stats, JSON_THROW_ON_ERROR));
    }

    /** @param  list<array<string, mixed>>  $stats */
    private static function countGoals(array $stats): int
    {
        return array_sum(array_map(fn (array $stat) => count($stat['goals']), $stats));
    }

    private static function errorOf(Response $response): string
    {
        $error = $response->json('error');

        return "HTTP {$response->status()}".(is_string($error) ? " : {$error}" : '');
    }

    /** @return list<string> */
    private static function detailsOf(Response $response): array
    {
        $details = $response->json('details');

        return array_slice(array_values(array_filter(is_array($details) ? $details : [], is_string(...))), 0, self::MAX_DETAILS);
    }
}
