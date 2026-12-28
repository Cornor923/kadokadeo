<?php

namespace App\Services;

use App\Contracts\ReplayVerifier;
use App\Models\Run;
use App\Settings\AntiCheatSettings;
use App\Support\GameBuilds\GameBuildArchive;
use App\Support\ReplayHeader;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

/**
 * Plays the replay of a run again in a headless Chrome (resources/js/replay-verifier/verify.mjs), with the version of
 * the game it was recorded with, and gives the score it ends with.
 */
class NodeReplayVerifier implements ReplayVerifier
{
    // a script of the verifier still running that long after its own timeout is killed
    public const KILL_AFTER_SECONDS = 30;

    public function __construct(private readonly GameBuildArchive $archive) {}

    public function verify(Run $run, array $input = [], bool $currentBundle = false): array
    {
        // (the game would start a live game instead, and the verifier wait for its replay until its timeout)
        if (ReplayHeader::parse($run->replay) === null) {
            return ['ok' => false, 'error' => 'not a replay of the game'];
        }
        $game = $run->game;
        $gamedata = $currentBundle ? $game->gamedata : $this->archive->gamedataFor($game, $run->gameBuild);
        if ($gamedata === null) {
            return ['ok' => false, 'error' => 'no bundle for this game'];
        }
        $key = $game->game_key;
        $bundle = $gamedata['file'] === "/gamesdata/{$key}.js"
            ? @file_get_contents(public_path("gamesdata/{$key}.js"))
            : $this->archive->bundle($key, $gamedata['hash']);
        if (!$bundle) {
            return ['ok' => false, 'error' => "bundle {$gamedata['file']} not found"];
        }

        $dir = storage_path('app/replay-verifier/runs/'.Str::random(16));
        File::ensureDirectoryExists($dir);
        try {
            file_put_contents("{$dir}/bundle.js", $bundle);
            file_put_contents("{$dir}/input.json", json_encode($input + [
                'bundle' => "{$dir}/bundle.js",
                'gameClass' => $game->pascal_name,
                'gameName' => $key,
                // the size of its canvas (resources/js/components/games/GameScript.vue)
                'arkadeo' => (bool) $game->is_arkadeo,
                'seed' => $run->seed,
                'replay' => $run->replay,
                'assetBase' => $gamedata['asset_base'] ?? null,
                // an ES module (resources/js/games/builds/bundle.mjs) or a classic script (older versions)
                'module' => (bool) ($gamedata['module'] ?? false),
                // the config of the analyzer of the game (none: no analysis)
                'analysis' => app(AntiCheatSettings::class)->hasAnalyzer($key) ? (object) app(AntiCheatSettings::class)->analysisConfig($key) : null,
            ]));

            $result = $this->node(['verify.mjs', "{$dir}/input.json"], app(AntiCheatSettings::class)->verifier_timeout);
            if (!isset($result['ok'])) {
                return ['ok' => false, 'error' => $result['error'] ?? 'no result'];
            }

            return $result;
        } catch (\Throwable $e) {
            return ['ok' => false, 'error' => Str::limit($e->getMessage(), 500)];
        } finally {
            File::deleteDirectory($dir);
        }
    }

    // resources/js/replay-verifier/check.mjs: Node, the browser (downloaded first when there is none and $install), its
    // missing system libraries, WebGL and fonts
    public function diagnose(bool $install = false): array
    {
        try {
            return $this->node(array_filter(['check.mjs', $install ? '--install' : null]), $install ? 600 : 120);
        } catch (\Throwable $e) {
            return ['error' => Str::limit($e->getMessage(), 500)];
        }
    }

    /**
     * Runs a script of resources/js/replay-verifier: its result is the last line of its output (JSON).
     *
     * @return array<string, mixed>
     */
    private function node(array $args, int $timeout): array
    {
        $args[0] = base_path('resources/js/replay-verifier/'.$args[0]);
        $process = new Process(
            [config('kado.replay_verifier.node'), ...$args],
            base_path(),
            // the script ends itself after $timeout, its browser killed (cdp.mjs)
            array_filter(['BROWSER' => config('kado.replay_verifier.browser'), 'KADO_VERIFIER_TIMEOUT' => $timeout]),
        );
        // only when the script is stuck: Process kills it at once, its browser is left running (until
        // kado:replay-verifier:reap)
        $process->setTimeout($timeout + self::KILL_AFTER_SECONDS);
        $process->run();

        $lines = array_filter(explode("\n", trim($process->getOutput())));
        $result = json_decode((string) end($lines), true);
        if (!is_array($result)) {
            return ['error' => 'no result: '.Str::limit($process->getErrorOutput() ?: $process->getOutput(), 500)];
        }

        return $result;
    }
}
