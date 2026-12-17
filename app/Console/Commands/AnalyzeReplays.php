<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\SelectsRunsWithReplay;
use App\Contracts\ReplayVerifier;
use App\Models\Game;
use App\Models\Run;
use App\Settings\AntiCheatSettings;
use Illuminate\Console\Command;

// ANTI CHEAT: the analyzer of a game (resources/js/replay-verifier/analyzers) on the replays of its past runs, to set
// its thresholds (admin « Paramètres > Anti-triche ») before its results put runs in the queue of the suspicious runs
class AnalyzeReplays extends Command
{
    use SelectsRunsWithReplay;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'kado:replays:analyze {game : game_key of the game (binary...)} {--since= : runs finished since this date} {--limit=50 : number of runs (the latest)} {--user= : runs of this user id only} {--metrics= : other metrics of the analyzer shown as columns, comma separated (lookaheadRate,instantRate...)} {--json= : also write every result (metrics of the analyzer included) to this file}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Run the analyzer of a game on the replays of its runs and show its metrics (nothing is stored)';

    /**
     * Execute the console command.
     */
    public function handle(ReplayVerifier $verifier)
    {
        $key = (string) $this->argument('game');
        if (!app(AntiCheatSettings::class)->hasAnalyzer($key)) {
            $this->error("No analyzer for {$key} (resources/js/replay-verifier/analyzers/{$key}.mjs), or the analysis is off (admin « Paramètres > Anti-triche »).");

            return self::FAILURE;
        }
        $game = Game::all()->first(fn (Game $g) => $g->game_key === $key);
        if (!$game) {
            $this->error("No game {$key}.");

            return self::FAILURE;
        }

        $runs = $this->latestRunsWithReplay($game, (int) $this->option('limit'), fn ($q) => $q
            ->when($this->option('since'), fn ($q, $since) => $q->where('completed_at', '>=', $since))
            ->when($this->option('user'), fn ($q, $user) => $q->where('user_id', $user)));
        if ($runs->isEmpty()) {
            $this->info('Aucune partie avec un replay lisible.');

            return self::SUCCESS;
        }

        $rows = [];
        $rates = [];
        $results = [];
        // the metrics of a game that the common columns don't show (see its analyzer)
        $extra = array_values(array_filter(array_map('trim', explode(',', (string) $this->option('metrics')))));
        $this->withProgressBar($runs, function (Run $run) use ($verifier, $extra, &$rows, &$rates, &$results) {
            $result = $verifier->verify($run);
            // a replay that no longer ends with the score of the run (a game changed since): its moves are not the ones
            // of the run, its analysis says nothing
            $diverged = $result['ok'] && (int) $result['score'] !== (int) $run->score;
            $results[] = ['run' => $run->id, 'user' => $run->user_id, 'score' => $run->score, 'is_cheat' => $run->is_cheat] + $result;
            $analysis = $result['analysis'] ?? null;
            $metrics = $analysis['metrics'] ?? [];
            $rate = $metrics['optimalRate'] ?? null;
            if ($rate !== null && !$diverged) {
                $rates[] = $rate;
            }
            $rows[] = [
                $run->id,
                $run->user?->display_name,
                $run->score,
                $run->is_cheat ? 'oui' : '',
                $metrics['decisions'] ?? '—',
                $rate ?? '—',
                $metrics['valueRate'] ?? '—',
                $metrics['medianDecisionFrames'] ?? '—',
                ...array_map(fn (string $name) => $metrics[$name] ?? '—', $extra),
                match (true) {
                    !$result['ok'] => 'erreur : '.$result['error'],
                    isset($analysis['error']) => $analysis['error'],
                    $diverged => "replay divergent (score {$result['score']})",
                    default => ($analysis['suspicious'] ?? false) ? 'SUSPECT : '.implode(' ; ', $analysis['reasons'] ?? []) : '',
                },
            ];
        });
        $this->newLine(2);
        if ($this->option('json')) {
            file_put_contents($this->option('json'), json_encode($results, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        }

        $this->table(['Partie', 'Joueur', 'Score', 'Triche', 'Coups', 'Meilleur coup', 'Points / max', 'Temps médian (frames)', ...$extra, ''], $rows);

        if ($rates) {
            sort($rates);
            $at = fn (float $p) => $rates[(int) min(count($rates) - 1, floor($p * count($rates)))];
            $this->info(sprintf('Taux de meilleur coup sur %d parties : p50 %s, p90 %s, p99 %s, max %s', count($rates), $at(0.5), $at(0.9), $at(0.99), end($rates)));
        }

        return self::SUCCESS;
    }
}
