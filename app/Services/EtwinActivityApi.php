<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * The activity API of Eternaltwin (https://eternaltwin.org/docs/app/etwin-activity), called as the site: the id and the secret
 * of its OAuth client say which app and channel it speaks for.
 */
class EtwinActivityApi
{
    private const CONNECT_TIMEOUT = 5;

    private const TIMEOUT = 30;

    // (Eternaltwin lists everything there is to fix)
    private const MAX_DETAILS = 100;

    /**
     * Replaces the whole catalogue: 204 once accepted.
     *
     * @param  list<array<string, mixed>>  $stats
     *
     * @throws ConnectionException
     */
    public function putCatalog(array $stats): Response
    {
        return $this->client()->put('catalog', ['stats' => $stats]);
    }

    /**
     * The values of at most 100 players, totals by achievement: the levels they reach are unlocked, without telling anybody
     * when silent. 200 with a status by player, 422 for the whole call when one achievement is not in the catalogue.
     *
     * @param  array<string, non-empty-array<string, int>>  $statsByPlayer  by Eternaltwin id
     *
     * @throws ConnectionException
     */
    public function postStats(array $statsByPlayer, bool $silent): Response
    {
        $items = array_map(fn (string $id, array $stats) => ['user_id' => $id, 'stats' => $stats], array_keys($statsByPlayer), $statsByPlayer);

        return $this->client()->post('stats', ['silent' => $silent, 'items' => $items]);
    }

    /**
     * Everything the site said about a player: 204, even when there was nothing.
     *
     * @throws ConnectionException
     */
    public function deleteUser(string $etwinId): Response
    {
        return $this->client()->delete("users/{$etwinId}");
    }

    public static function errorOf(Response $response): string
    {
        $error = $response->json('error');

        return "HTTP {$response->status()}".(is_string($error) ? " : {$error}" : '');
    }

    /** @return list<string> */
    public static function detailsOf(Response $response): array
    {
        $details = $response->json('details');

        return array_slice(array_values(array_filter(is_array($details) ? $details : [], is_string(...))), 0, self::MAX_DETAILS);
    }

    // whom the site speaks for, and where: what one Eternaltwin accepted says nothing of another (a database copied elsewhere)
    public function channel(): string
    {
        return config('services.etwin.oauthId').' '.$this->url();
    }

    private function client(): PendingRequest
    {
        return Http::baseUrl($this->url())
            ->withBasicAuth((string) config('services.etwin.oauthId'), (string) config('services.etwin.oauthSecret'))
            ->acceptJson()
            ->asJson()
            // (a redirected PUT or POST would become a GET)
            ->withoutRedirecting()
            ->connectTimeout(self::CONNECT_TIMEOUT)
            ->timeout(self::TIMEOUT);
    }

    private function url(): string
    {
        return rtrim((string) config('services.etwin.eternaltwinUrl'), '/').'/api/v1/activity';
    }
}
