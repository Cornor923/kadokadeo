<?php

namespace Tests\Concerns;

use App\Models\User;
use Closure;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

// the activity API of Eternaltwin (crates/services/src/activity.rs): a level reached is unlocked once, and stays when the value
// goes down
trait FakesEternaltwinActivity
{
    /** @var list<array{method: string, url: string, data: array<string, mixed>}> the calls about the players */
    protected array $calls = [];

    /** @var array<string, list<int>> the targets by achievement */
    protected array $catalog = [];

    /** @var array<string, array<string, int>> */
    protected array $values = [];

    /** @var array<string, array<string, bool>> the levels of each player: true when nobody was told */
    protected array $goals = [];

    /** @var list<string> the players who never signed in */
    protected array $unknown = [];

    // another answer to the calls about the players: null for the usual one
    protected ?Closure $answer = null;

    protected function fakeEternaltwin(): void
    {
        Http::fake(function (Request $request) {
            if (str_ends_with($request->url(), '/catalog')) {
                $this->catalog = array_map(fn (array $goals) => array_column($goals, 'score'), array_column($request['stats'], 'goals', 'key'));

                return Http::response('', 204);
            }
            $this->calls[] = ['method' => $request->method(), 'url' => $request->url(), 'data' => $request->data()];

            return ($this->answer ? ($this->answer)($request) : null) ?? $this->receive($request);
        });
    }

    protected function receive(Request $request): PromiseInterface
    {
        if ($request->method() === 'DELETE') {
            $id = basename($request->url());
            unset($this->values[$id], $this->goals[$id]);

            return Http::response('', 204);
        }
        $items = [];
        foreach ($request['items'] as ['user_id' => $id, 'stats' => $stats]) {
            if ($unknownStats = array_diff_key($stats, $this->catalog)) {
                return Http::response(['error' => 'unknown stats: '.implode(', ', array_keys($unknownStats))], 422);
            }
            $items[] = ['user_id' => $id, 'status' => in_array($id, $this->unknown, true) ? 'UnknownUser' : 'Ok', 'unlocked' => []];
        }
        foreach ($request['items'] as ['user_id' => $id, 'stats' => $stats]) {
            if (in_array($id, $this->unknown, true)) {
                continue;
            }
            $this->values[$id] = [...$this->values[$id] ?? [], ...$stats];
            foreach ($stats as $key => $value) {
                foreach (array_filter($this->catalog[$key], fn (int $target) => $target <= $value) as $target) {
                    $this->goals[$id]["{$key} {$target}"] ??= $request['silent'];
                }
            }
        }

        return Http::response(['items' => $items]);
    }

    /** @return array<string, bool> */
    protected function goalsOf(User $user): array
    {
        $goals = $this->goals[$user->etwin_id] ?? [];
        ksort($goals);

        return $goals;
    }
}
