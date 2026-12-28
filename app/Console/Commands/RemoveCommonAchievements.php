<?php

namespace App\Console\Commands;

use App\Models\Achievement;
use App\Models\AchievementLevel;
use App\Models\UserAchievementProgress;
use App\Services\AchievementService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

// The « stars » and « paradise_league » achievements of each game deleted with the progress of the players, once the ones of the
// site replace them (kado:achievements:fill-site). Refused while a player is not filled, or when one of their levels was given a
// reward or a skin in the admin: the players would lose the way to it, to be decided by hand.
class RemoveCommonAchievements extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'kado:achievements:remove-common {--dry-run : only say what would be deleted}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Delete the stars and Paradise league achievements of each game, replaced by the ones of the site';

    /**
     * Execute the console command.
     */
    public function handle(AchievementService $achievements): int
    {
        $common = Achievement::query()->with('game')->whereNotNull('game_id')->whereIn('key', ['stars', 'paradise_league'])->get();
        if ($common->isEmpty()) {
            $this->info('Les anciens succès communs sont déjà supprimés.');

            return self::SUCCESS;
        }

        $given = AchievementLevel::query()
            ->with('achievement.game')
            ->whereIn('achievement_id', $common->modelKeys())
            ->where(fn ($query) => $query->where('reward', '>', 0)->orWhereNotNull('skin'))
            ->orderBy('id')
            ->get();
        if ($given->isNotEmpty()) {
            $this->error('Rien n\'est supprimé : ces paliers ont reçu une récompense ou un skin dans l\'admin.');
            foreach ($given as $level) {
                $this->line("- {$level->achievement->game->name}, {$level->achievement->key}, palier {$level->level} : {$level->reward} points Kado, ".($level->skin ?? 'aucun skin'));
            }

            return self::FAILURE;
        }

        $toFill = $achievements->playersToFill();
        if ($toFill !== 0) {
            $this->error($toFill === null
                ? 'Rien n\'est supprimé : un succès du site manque ou n\'est pas actif.'
                : "Rien n'est supprimé : les succès du site de {$toFill} joueur(s) ne sont pas remplis (kado:achievements:fill-site).");

            return self::FAILURE;
        }

        $progresses = UserAchievementProgress::query()->whereIn('achievement_id', $common->modelKeys());
        $counts = "{$common->count()} succès communs et {$progresses->count()} progression(s) de joueurs";
        if ($this->option('dry-run')) {
            $this->info("À supprimer : {$counts}.");

            return self::SUCCESS;
        }

        DB::transaction(function () use ($common, $progresses) {
            $progresses->delete();
            Achievement::query()->whereKey($common->modelKeys())->delete();
        });
        $this->info("Supprimés : {$counts}.");

        return self::SUCCESS;
    }
}
