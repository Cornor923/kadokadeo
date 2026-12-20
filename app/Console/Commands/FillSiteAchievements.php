<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\AchievementService;
use App\Services\PeriodClosure;
use App\Services\ProgressSender;
use App\Settings\SiteSettings;
use Illuminate\Console\Command;
use Illuminate\Contracts\Cache\LockTimeoutException;

// The achievements of the site filled from the history of the players, their levels paid without a notification
// (AchievementService::fillSite): once seeded, and after a time with the achievements turned off. Run again, it only adds what
// is missing. Never during the close of a period: both lock the players and their achievements, in another order.
class FillSiteAchievements extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'kado:achievements:fill-site {--dry-run : only count the players}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Fill the achievements of the site from the history of the players';

    /**
     * Execute the console command.
     */
    public function handle(AchievementService $achievements, SiteSettings $settings, PeriodClosure $closure, ProgressSender $sender): int
    {
        if (!$settings->achievements_enabled) {
            $this->error('Les succès sont désactivés : rien n\'est rempli ni payé.');

            return self::FAILURE;
        }
        $players = $achievements->playersToFill();
        if ($players === null) {
            $this->error('Un succès du site manque ou n\'est pas actif (dans l\'admin, « Succès » : « Mettre à jour les succès », puis l\'onglet « Succès du site »).');

            return self::FAILURE;
        }
        $this->info("{$players} joueur(s) à remplir.");
        if ($this->option('dry-run')) {
            return self::SUCCESS;
        }

        $lock = $closure->lock();
        if (!$lock->get()) {
            $this->error('Une clôture de période est en cours.');

            return self::FAILURE;
        }
        // (Eternaltwin does not tell these levels either)
        $sending = $sender->lock(3600);
        try {
            $sending->block(60);
            $sender->importSiteAgain();

            return $this->fill($achievements);
        } catch (LockTimeoutException) {
            $this->error('Un envoi à Eternaltwin est en cours.');

            return self::FAILURE;
        } finally {
            $sending->release();
            $lock->release();
        }
    }

    private function fill(AchievementService $achievements): int
    {
        $levels = 0;
        $points = 0;
        $failed = 0;
        User::query()
            ->where(fn ($query) => $query
                ->whereExists(fn ($stars) => $stars->from('game_period_stars')->whereColumn('user_id', 'users.id'))
                ->orWhereExists(fn ($promotions) => $promotions->from('league_promotions')->whereColumn('user_id', 'users.id')))
            ->lazyById(200)
            ->each(function (User $user) use ($achievements, &$levels, &$points, &$failed) {
                try {
                    $reached = $achievements->fillSite($user);
                    $levels += $reached->count();
                    $points += $reached->sum('reward');
                } catch (\Throwable $e) {
                    report($e);
                    $failed++;
                }
            });
        $this->info("{$levels} palier(s) atteint(s), {$points} points Kado donnés, {$failed} joueur(s) en échec.");

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
