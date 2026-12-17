<?php

namespace App\Jobs;

use App\Contracts\ReplayVerifier;
use App\Enums\RunVerification;
use App\Events\UserRefresh;
use App\Models\ReplayVerification;
use App\Models\Run;
use App\Services\AchievementService;
use App\Services\RunOutcome;
use App\Services\SuspicionService;
use App\Settings\AntiCheatSettings;
use App\Support\Realtime;
use App\Support\ReplayHeader;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Spatie\DiscordAlerts\Facades\DiscordAlert;

/**
 * ANTI CHEAT: the score of a run is sent by the game, which a player can modify. Its replay is played again on the
 * server: a run whose replay ends with another score (or without replay) is flagged as cheated.
 */
class VerifyRunReplay implements ShouldQueue
{
    use Queueable;

    public $tries = 1;

    // the same failure of the verifier (no browser...) fails every run: one alert on Discord for it per period
    private const FAILURE_ALERT_EVERY_SECONDS = 3600;

    // the verifier has its own timeout (AntiCheatSettings::$verifier_timeout): a bit more for the job
    public $timeout;

    public function __construct(public string $runId)
    {
        $this->timeout = app(AntiCheatSettings::class)->verifier_timeout + 60;
    }

    public function handle(ReplayVerifier $verifier, RunOutcome $outcome, SuspicionService $suspicion, AchievementService $achievements): void
    {
        $run = Run::with('game', 'gameBuild', 'user')->find($this->runId);
        if (!$run || $run->completed_at === null) {
            return;
        }

        // the game always sends a replay it can read
        if (ReplayHeader::parse($run->replay) === null) {
            $this->finish($run, RunVerification::NO_REPLAY);
            $outcome->markCheated($run);
            $this->alert($run, 'partie sans replay valide : marquée comme triche');

            return;
        }

        $start = hrtime(true);
        $result = $verifier->verify($run, ['stats' => true]);
        $durationMs = intdiv(hrtime(true) - $start, 1_000_000);
        if (!$result['ok']) {
            $this->finish($run, RunVerification::FAILED, ['error' => $result['error'], 'duration_ms' => $durationMs]);
            // a replay that makes the game crash proves nothing: in the queue of the suspicious runs
            $suspicion->recordUnverifiable($run, (string) $result['error']);
            $this->alert($run, "vérification impossible : {$result['error']}", $this->failureKey($result['error']));

            return;
        }

        $details = [
            'replay_score' => $result['score'],
            'frames' => $result['frames'] ?? null,
            'duration_ms' => $durationMs,
            // the analyzer of the moves of the game (resources/js/replay-verifier/analyzers)
            'analysis' => $result['analysis'] ?? null,
        ];
        if ((int) $result['score'] !== (int) $run->score) {
            $this->finish($run, RunVerification::MISMATCH, $details);
            $scores = "score envoyé {$run->score}, score du replay {$result['score']}";
            // a game whose replays can end differently: an admin decides
            if (app(AntiCheatSettings::class)->isUntrustedGame($run->game->game_key)) {
                $this->alert($run, "{$scores} (jeu aux replays non fiables : à vérifier à la main)");

                return;
            }
            $outcome->markCheated($run);
            $this->alert($run, "{$scores} : marquée comme triche");

            return;
        }

        $this->finish($run, RunVerification::VERIFIED, $details);
        // the right score, but moves of a solver?
        $suspicion->recordAnalysis($run, $result['analysis'] ?? null);
        // the right score, but other stats?
        $this->checkStats($run, $result, $suspicion, $achievements);
    }

    // The achievements read the stats sent by the game, which the score does not prove. A replay played by another
    // version of the game can give other stats (the versions of the games are off in production): the run counts with
    // the ones of its replay, and an admin looks at it, nothing is sanctioned.
    private function checkStats(Run $run, array $result, SuspicionService $suspicion, AchievementService $achievements): void
    {
        if (!array_key_exists('stats', $result) || app(AntiCheatSettings::class)->isUntrustedGame($run->game->game_key) || !$achievements->canCorrect($run)) {
            return;
        }
        $sent = $run->score_details ?? [];
        $replayed = $result['stats'] ?? [];
        if ($achievements->givesTheSame($run, $replayed)) {
            return;
        }

        $achievements->correctRunStats($run, $replayed);
        $suspicion->recordStatsMismatch($run, $sent, $replayed);
        Realtime::send(new UserRefresh($run->user_id));
    }

    private function finish(Run $run, RunVerification $verification, array $details = []): void
    {
        $run->update(['verification' => $verification, 'verified_at' => now()]);
        ReplayVerification::create([
            'run_id' => $run->id,
            'game_id' => $run->game_id,
            'status' => $verification,
            'score' => $run->score,
            ...$details,
        ]);
    }

    // a failure without what changes from one run to another (numbers, temporary paths): the same cause, the same key
    private function failureKey(string $error): string
    {
        return 'replay-verifier:failure-alert:'.md5(preg_replace('/[0-9A-Za-z]{16,}|\d+/', '#', Str::limit($error, 300)));
    }

    // logged, and sent on Discord: with a $throttleKey, once per FAILURE_ALERT_EVERY_SECONDS only
    private function alert(Run $run, string $message, ?string $throttleKey = null): void
    {
        $message = sprintf('Partie %s de %s (%s) : %s', $run->id, $run->user?->display_name, $run->game?->name, $message);
        info($message);
        if (!config('discord-alerts.webhook_urls.default')) {
            return;
        }
        if ($throttleKey !== null) {
            if (!Cache::add($throttleKey, true, self::FAILURE_ALERT_EVERY_SECONDS)) {
                return;
            }
            $message .= ' (les échecs identiques de la prochaine heure ne sont pas envoyés ici : voir Paramètres > Vérificateur de replays)';
        }
        DiscordAlert::message($message);
    }
}
