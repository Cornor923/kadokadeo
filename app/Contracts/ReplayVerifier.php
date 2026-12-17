<?php

namespace App\Contracts;

use App\Models\Run;

/**
 * Plays the replay of a run again, out of the browser of the player, and says how it ends: the score, the frames, the
 * stats of the achievements, the analysis of the moves. App\Services\NodeReplayVerifier plays it in a headless Chrome
 * (resources/js/replay-verifier); the tests give their results with Tests\Fakes\FakeReplayVerifier. What is done with the
 * result is not its business (App\Jobs\VerifyRunReplay), nor which runs are verified (App\Services\RunOutcome).
 */
interface ReplayVerifier
{
    /**
     * @param  array<string, mixed>  $input  what changes in the input of the verifier (stats, analysis...)
     * @param  bool  $currentBundle  played by the bundle of today, not by the version it was recorded with (a game
     *                               compared with itself: kado:replays:compare)
     * @return array{ok: bool, score?: int, frames?: int, error?: string, analysis?: array, stats?: mixed}
     */
    public function verify(Run $run, array $input = [], bool $currentBundle = false): array;

    /**
     * What the verifier needs on this server, the browser installed first when there is none and $install.
     *
     * @return array<string, mixed>
     */
    public function diagnose(bool $install = false): array;
}
