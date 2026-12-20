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
            // (a redirected PUT would become a GET)
            ->withoutRedirecting()
            ->connectTimeout(self::CONNECT_TIMEOUT)
            ->timeout(self::TIMEOUT);
    }

    private function url(): string
    {
        return rtrim((string) config('services.etwin.eternaltwinUrl'), '/').'/api/v1/activity';
    }
}
