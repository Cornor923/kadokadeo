<?php

namespace Tests\Fakes;

use App\Contracts\ReplayVerifier;
use App\Models\Run;
use Closure;

// gives the result it was given (or computed by $result from the run) instead of playing the replay in Chrome
class FakeReplayVerifier implements ReplayVerifier
{
    /** @var list<array{run: string, input: array<string, mixed>, currentBundle: bool}> */
    public array $calls = [];

    public function __construct(private array|Closure $result) {}

    public function verify(Run $run, array $input = [], bool $currentBundle = false): array
    {
        $this->calls[] = ['run' => $run->id, 'input' => $input, 'currentBundle' => $currentBundle];

        return $this->result instanceof Closure ? ($this->result)($run) : $this->result;
    }

    public function diagnose(bool $install = false): array
    {
        return ['ok' => true];
    }
}
