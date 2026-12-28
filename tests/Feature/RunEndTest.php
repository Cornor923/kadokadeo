<?php

namespace Tests\Feature;

use App\Enums\RunVerification;
use App\Jobs\EvaluateRunSuspicion;
use App\Jobs\VerifyRunReplay;
use App\Models\DailyGame;
use App\Models\Game;
use App\Models\GamePeriodStar;
use App\Models\Period;
use App\Models\Run;
use App\Models\User;
use App\Models\UserAchievementProgress;
use App\Models\UserStar;
use App\Services\AchievementService;
use App\Services\ClanRunService;
use App\Services\Rankings;
use App\Services\RunOutcome;
use App\Services\RunPayloadDecoder;
use App\Settings\AntiCheatSettings;
use App\Settings\ReplaySettings;
use App\Settings\SiteSettings;
use Database\Seeders\AchievementsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\WithoutStarRewards;
use Tests\TestCase;
use Tests\Unit\ReplayHeaderTest;

class RunEndTest extends TestCase
{
    use RefreshDatabase, WithoutStarRewards;

    /**
     * Same encryption as the game client (KadoEndRun): AES-128-CTR payload, AES key encrypted with the RSA public key.
     */
    private function encryptRun(array $request): array
    {
        $json = json_encode($request);
        $aesKey = random_bytes(16);
        $iv = random_bytes(16);
        $cipher = openssl_encrypt($json, 'aes-128-ctr', $aesKey, OPENSSL_RAW_DATA, $iv);
        openssl_public_encrypt(base64_encode($aesKey), $encryptedKey, app(RunPayloadDecoder::class)->getPublicKey());

        return [
            'payload' => base64_encode($iv.$cipher),
            'key' => base64_encode($encryptedKey),
            'sign' => base64_encode(hash_hmac('sha256', $json, $aesKey, true)),
        ];
    }

    public function test_it_serves_the_current_public_key_without_cache(): void
    {
        $response = $this->getJson('/api/runs/public-key')->assertOk();

        $this->assertSame(app(RunPayloadDecoder::class)->getPublicKey(), $response->json('data.public_key'));
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
    }

    private function dailyGame(Carbon $day): DailyGame
    {
        return DailyGame::query()->create([
            'day' => $day->toDateString(),
            'game_id' => Game::factory()->create()->id,
            'seed' => 'seed',
            'contract_score' => 100,
            'contract_points' => 5,
        ]);
    }

    private function finishDailyRun(DailyGame $dailyGame, User $user): TestResponse
    {
        $run = Run::factory()->for($dailyGame->game)->for($user)->create([
            'score' => null,
            'completed_at' => null,
            'daily_game_id' => $dailyGame->id,
        ]);
        Sanctum::actingAs($user);

        return $this->postJson("/api/runs/{$run->id}/finish", $this->encryptRun([
            'run_id' => $run->id,
            'score' => 150,
            'timestamp' => now()->timestamp,
            'replay' => null,
            'data' => [],
            'ac' => 0,
        ]));
    }

    public function test_a_daily_run_finished_after_the_end_of_its_period_is_refused(): void
    {
        $this->travelTo(now()->next('Monday')->startOfDay()->addMinutes(4));
        Period::factory()->create(['start_at' => now()->subDays(14), 'end_at' => now()->subDay()->endOfDay()]);
        $dailyGame = $this->dailyGame(now()->subDay());
        $user = User::factory()->create(['kado_points' => 0]);

        $this->finishDailyRun($dailyGame, $user)->assertStatus(409);

        $this->assertNull($dailyGame->runs()->first()->score);
        $this->assertSame(0, $user->fresh()->kado_points);
    }

    // the ranking is read from the runs until the end of the period: yesterday's game may still end after midnight
    public function test_a_daily_run_finished_the_next_day_of_the_same_period_counts(): void
    {
        $this->travelTo(now()->next('Monday')->startOfDay()->addDays(3)->addMinutes(4));
        Period::factory()->create(['start_at' => now()->subDays(3)->startOfDay(), 'end_at' => now()->addDays(10)]);
        $dailyGame = $this->dailyGame(now()->subDay());

        $this->finishDailyRun($dailyGame, User::factory()->create())->assertOk();

        $this->assertSame(150, $dailyGame->runs()->first()->score);
    }

    public function test_a_run_sent_twice_is_only_rewarded_once(): void
    {
        $user = User::factory()->create(['kado_points' => 0]);
        $game = Game::factory()->create();
        $run = Run::factory()->for($game)->for($user)->create([
            'score' => 0,
            'completed_at' => null,
            'contract_score' => 100,
            'contract_points' => 5,
        ]);
        Sanctum::actingAs($user);

        $body = $this->encryptRun([
            'run_id' => $run->id,
            'score' => 150,
            'timestamp' => now()->timestamp,
            'replay' => null,
            'data' => [],
            'ac' => 0,
        ]);

        $this->postJson("/api/runs/{$run->id}/finish", $body)->assertOk();
        $this->postJson("/api/runs/{$run->id}/finish", $body)->assertStatus(409);

        $this->assertSame(150, $run->fresh()->score);
        $this->assertSame(5, $user->fresh()->kado_points);

        // whatever it sends: the game forgets it only on a 409
        $this->postJson("/api/runs/{$run->id}/finish", [...$body, 'sign' => base64_encode('forged')])->assertStatus(409);
    }

    // what the game sends at its game over (xianxiang.Game.gameOver), read by the rules of its achievements
    public function test_the_stats_of_a_run_of_xian_xiang_reach_its_achievements(): void
    {
        $this->setSettings(SiteSettings::class, ['achievements_enabled' => true]);
        $user = User::factory()->create(['kado_points' => 0]);
        $game = Game::factory()->create(['name' => 'Xian-Xiang']);
        $this->seed(AchievementsSeeder::class);
        $run = Run::factory()->for($game)->for($user)->create(['score' => 0, 'completed_at' => null]);
        Sanctum::actingAs($user);

        $this->postJson("/api/runs/{$run->id}/finish", $this->encryptRun([
            'run_id' => $run->id,
            'score' => 14700,
            'timestamp' => now()->timestamp,
            'replay' => null,
            'data' => ['c' => [0, 0, 9, 12], 'p' => [2, 2, 3, 5], 'n' => 4],
            'ac' => 0,
        ]))->assertOk();

        $values = UserAchievementProgress::query()->with('achievement')->get()->pluck('current_value', 'achievement.key')->all();
        $this->assertSame(42, $values['total_tiles']);
        $this->assertSame(4, $values['perfect_neighbours']);
        $this->assertSame(12, $values['perfect_pairs']);
        $this->assertSame(1, $values['no_one_point_pair']);
        $this->assertSame(2, $values['perfect_colors']);
        $this->assertSame(0, $values['min_score']);
    }

    // what the game sends at its game over (minirace.Game.gameOver), read by the rules of its achievements
    public function test_the_stats_of_a_run_of_mini_race_reach_its_achievements(): void
    {
        $this->setSettings(SiteSettings::class, ['achievements_enabled' => true]);
        $user = User::factory()->create(['kado_points' => 0]);
        $game = Game::factory()->create(['name' => 'Mini-Race']);
        $this->seed(AchievementsSeeder::class);
        $run = Run::factory()->for($game)->for($user)->create(['score' => 0, 'completed_at' => null]);
        Sanctum::actingAs($user);

        $this->postJson("/api/runs/{$run->id}/finish", $this->encryptRun([
            'run_id' => $run->id,
            'score' => 61000,
            'timestamp' => now()->timestamp,
            'replay' => null,
            'data' => [
                '_ot' => [[8, 975, 1], [9, 600, 2], [11, 0], [24, 120]],
                '_lp' => [[0, 1], [0, 0], [1, 0], [0, 0]],
                '_pa' => [3, 2, 2],
                '_x' => 1,
            ],
            'ac' => 0,
        ]))->assertOk();

        $values = UserAchievementProgress::query()->with('achievement')->get()->pluck('current_value', 'achievement.key')->all();
        $this->assertSame(2, $values['fast_lap']);
        $this->assertSame(3, $values['clean_laps']);
        $this->assertSame(2, $values['pink_overtakes']);
        $this->assertSame(1, $values['exploded']);
        $this->assertSame(1, $values['slow_lap']);
        $this->assertSame(1, $values['perfect_first_lap']);
        // Pilotage économique and maîtrisé, Auto-tamponneuse, Hors délai, Coup d'essai
        $this->assertSame(40 + 200 + 100 + 400 + 800, $user->fresh()->kado_points);
    }

    public function test_the_stats_of_a_run_of_tout_caen_reach_its_achievements(): void
    {
        $this->setSettings(SiteSettings::class, ['achievements_enabled' => true]);
        $user = User::factory()->create(['kado_points' => 0]);
        $game = Game::factory()->create(['name' => 'Tout-Caen']);
        $this->seed(AchievementsSeeder::class);
        $run = Run::factory()->for($game)->for($user)->create(['score' => 0, 'completed_at' => null]);
        Sanctum::actingAs($user);

        $this->postJson("/api/runs/{$run->id}/finish", $this->encryptRun([
            'run_id' => $run->id,
            'score' => 79400,
            'timestamp' => now()->timestamp,
            'replay' => null,
            'data' => [
                'g' => 8,
                'c' => 7,
                'd' => 32,
                'sg' => 1,
                'fl' => 3,
                'l1' => 2450,
            ],
            'ac' => 0,
        ]))->assertOk();

        $values = UserAchievementProgress::query()->with('achievement')->get()->pluck('current_value', 'achievement.key')->all();
        $this->assertSame(8, $values['golden_fish']);
        $this->assertSame(7, $values['big_combo']);
        $this->assertSame(32, $values['dives']);
        $this->assertSame(1, $values['solo_golden']);
        $this->assertSame(1, $values['fast_level']);
        $this->assertSame(2450, $values['level1_score']);
        // Écaille Brillante, Joli coup de bec, Petite Trempette, Pêche à la ligne, Pas le temps de niaiser, One shot!
        $this->assertSame(40 + 40 + 40 + 100 + 400 + 800, $user->fresh()->kado_points);
    }

    public function test_the_stats_of_a_run_of_twin_spirit_reach_its_achievements(): void
    {
        $this->setSettings(SiteSettings::class, ['achievements_enabled' => true]);
        $user = User::factory()->create(['kado_points' => 0]);
        $game = Game::factory()->create(['name' => 'Twin Spirit']);
        $this->seed(AchievementsSeeder::class);
        $run = Run::factory()->for($game)->for($user)->create(['score' => 0, 'completed_at' => null]);
        Sanctum::actingAs($user);

        $this->postJson("/api/runs/{$run->id}/finish", $this->encryptRun([
            'run_id' => $run->id,
            'score' => 39815,
            'timestamp' => now()->timestamp,
            'replay' => null,
            'data' => [
                'k' => 246,
                'v' => 0,
                'mc' => 113,
                'fd' => 1,
                'r' => 1,
                'sf' => 1,
                'ws' => 27572,
            ],
            'ac' => 0,
        ]))->assertOk();

        $values = UserAchievementProgress::query()->with('achievement')->get()->pluck('current_value', 'achievement.key')->all();
        $this->assertSame(246, $values['ships_killed']);
        $this->assertSame(0, $values['volt_kills']);
        $this->assertSame(113, $values['max_combo']);
        $this->assertSame(1, $values['futuna_first']);
        $this->assertSame(1, $values['kill_robert']);
        $this->assertSame(1, $values['shield_futuna']);
        $this->assertSame(27572, $values['wallis_score']);
        // Premières étincelles, Si j'ai besoin de rien..., Vengeaaaance !, Garde rapprochée
        $this->assertSame(40 + 100 + 400 + 400, $user->fresh()->kado_points);
    }

    public function test_the_stats_of_a_run_of_alchimie2_reach_its_achievements(): void
    {
        $this->setSettings(SiteSettings::class, ['achievements_enabled' => true]);
        $user = User::factory()->create(['kado_points' => 0]);
        $game = Game::factory()->create(['name' => 'Alchimie 2']);
        $this->seed(AchievementsSeeder::class);
        $run = Run::factory()->for($game)->for($user)->create(['score' => 0, 'completed_at' => null]);
        Sanctum::actingAs($user);

        $this->postJson("/api/runs/{$run->id}/finish", $this->encryptRun([
            'run_id' => $run->id,
            'score' => 175160,
            'timestamp' => now()->timestamp,
            'replay' => null,
            'data' => [
                't' => 56,
                'c' => 18,
                'd' => 2,
                'f' => 1,
                'g' => 0,
                'ro' => 0,
            ],
            'ac' => 0,
        ]))->assertOk();

        $values = UserAchievementProgress::query()->with('achievement')->get()->pluck('current_value', 'achievement.key')->all();
        $this->assertSame(56, $values['transformations']);
        $this->assertSame(18, $values['rocks']);
        $this->assertSame(2, $values['dynamites']);
        $this->assertSame(1, $values['fly']);
        $this->assertSame(0, $values['rock_overflow']);
        $this->assertSame(0, $values['gold']);
        // Géologue (10 cailloux), Option mouche à merde
        $this->assertSame(40 + 100, $user->fresh()->kado_points);
    }

    public function test_the_stats_of_a_run_of_alchimie_reach_its_achievements(): void
    {
        $this->setSettings(SiteSettings::class, ['achievements_enabled' => true]);
        $user = User::factory()->create(['kado_points' => 0]);
        $game = Game::factory()->create(['name' => 'Alchimie']);
        $this->seed(AchievementsSeeder::class);
        $run = Run::factory()->for($game)->for($user)->create(['score' => 0, 'completed_at' => null]);
        Sanctum::actingAs($user);

        $this->postJson("/api/runs/{$run->id}/finish", $this->encryptRun([
            'run_id' => $run->id,
            'score' => 363300,
            'timestamp' => now()->timestamp,
            'replay' => null,
            'data' => [
                'tr' => 131,
                'ch' => 6,
                'pi' => 3,
                'lf' => 10,
                'fs' => 0,
                'pe' => 1,
            ],
            'ac' => 0,
        ]))->assertOk();

        $values = UserAchievementProgress::query()->with('achievement')->get()->pluck('current_value', 'achievement.key')->all();
        $this->assertSame(131, $values['transformations']);
        $this->assertSame(6, $values['chain']);
        $this->assertSame(3, $values['pious']);
        $this->assertSame(0, $values['leaf_rush']);
        $this->assertSame(0, $values['flasks_screen']);
        $this->assertSame(1, $values['gold']);
        // the three chain levels (Apprenti/Alchimiste/Maître) and Orpailleur
        $this->assertSame(40 + 200 + 400 + 800, $user->fresh()->kado_points);
    }

    // what the game sends at its game over (pioutch.Game.gameOver), read by the rules of its achievements
    public function test_the_stats_of_a_run_of_pioutch_reach_its_achievements(): void
    {
        $this->setSettings(SiteSettings::class, ['achievements_enabled' => true]);
        $user = User::factory()->create(['kado_points' => 0]);
        $game = Game::factory()->create(['name' => 'Pioutch']);
        $this->seed(AchievementsSeeder::class);
        $run = Run::factory()->for($game)->for($user)->create(['score' => 0, 'completed_at' => null]);
        Sanctum::actingAs($user);

        $this->postJson("/api/runs/{$run->id}/finish", $this->encryptRun([
            'run_id' => $run->id,
            'score' => 24000,
            'timestamp' => now()->timestamp,
            'replay' => null,
            'data' => ['c' => 61, 's' => 52, 'l' => 5, 'f' => 4, 'lt' => [2, 2, 1, 0], 'fs' => 20500, 'mf' => 5],
            'ac' => 0,
        ]))->assertOk();

        $values = UserAchievementProgress::query()->with('achievement')->get()->pluck('current_value', 'achievement.key')->all();
        $this->assertSame(4, $values['furies_used']);
        $this->assertSame(52, $values['saved']);
        $this->assertSame(5, $values['lost']);
        $this->assertSame(1, $values['violet_lost']);
        $this->assertSame(20500, $values['clean_score']);
        $this->assertSame(5, $values['fury_stock']);
        // Colis fragile, Maître du référentiel bondissant, Folie fury-euse
        $this->assertSame(100 + 400 + 800, $user->fresh()->kado_points);
    }

    public function test_the_stats_of_a_run_of_bactery_reach_its_achievements(): void
    {
        $this->setSettings(SiteSettings::class, ['achievements_enabled' => true]);
        $user = User::factory()->create(['kado_points' => 0]);
        $game = Game::factory()->create(['name' => 'Bactery']);
        $this->seed(AchievementsSeeder::class);
        $run = Run::factory()->for($game)->for($user)->create(['score' => 0, 'completed_at' => null]);
        Sanctum::actingAs($user);

        $this->postJson("/api/runs/{$run->id}/finish", $this->encryptRun([
            'run_id' => $run->id,
            'score' => 17450,
            'timestamp' => now()->timestamp,
            'replay' => null,
            'data' => ['k' => 85, 'm' => 7, 'n' => 12, 'w' => 3, 'b' => 5],
            'ac' => 0,
        ]))->assertOk();

        $values = UserAchievementProgress::query()->with('achievement')->get()->pluck('current_value', 'achievement.key')->all();
        $this->assertSame(2, $values['few_bacteria']);
        $this->assertSame(5, $values['total_stars']);
        $this->assertSame(1, $values['high_scores']);
        $this->assertSame(85, $values['colored_marbles']);
        $this->assertSame(0, $values['palace']);
        $this->assertSame(3, $values['stones']);
        $this->assertSame(0, $values['tricolor']);
    }

    // what the game sends at its game over (kavern.Hero.animDone), read by the rules of its achievements
    public function test_the_stats_of_a_run_of_kavern_reach_its_achievements(): void
    {
        $this->setSettings(SiteSettings::class, ['achievements_enabled' => true]);
        $user = User::factory()->create(['kado_points' => 0]);
        $game = Game::factory()->create(['name' => 'Kavern']);
        $this->seed(AchievementsSeeder::class);
        $run = Run::factory()->for($game)->for($user)->create(['score' => 0, 'completed_at' => null]);
        Sanctum::actingAs($user);

        $this->postJson("/api/runs/{$run->id}/finish", $this->encryptRun([
            'run_id' => $run->id,
            'score' => 63000,
            'timestamp' => now()->timestamp,
            'replay' => null,
            'data' => ['b' => [12, 0, 40, 30, 20, 15, 8, 2], 'd' => 40, 'k' => 1, 'c' => 200, 'l' => 60, 'o' => 1, 'cf' => 2],
            'ac' => 0,
        ]))->assertOk();

        $values = UserAchievementProgress::query()->with('achievement')->get()->pluck('current_value', 'achievement.key')->all();
        $this->assertSame(115, $values['legumes']);
        $this->assertSame(12, $values['energies']);
        $this->assertSame(40, $values['depth']);
        $this->assertSame(1, $values['rock']);
        $this->assertSame(1, $values['oxygen']);
        $this->assertSame(2, $values['cauliflowers']);
        // Amateur de mandapomme de terre, Sprinteur, Fossoyeur, Tailleur de pierre, Bouffée d'air frais, T'es chou
        $this->assertSame(40 + 40 + 40 + 100 + 400 + 800, $user->fresh()->kado_points);
    }

    // what the game sends at its game over (kanjisadventure.Game.gameOver), read by the rules of its achievements
    public function test_the_stats_of_a_run_of_kanjis_adventure_reach_its_achievements(): void
    {
        $this->setSettings(SiteSettings::class, ['achievements_enabled' => true]);
        $user = User::factory()->create(['kado_points' => 0]);
        $game = Game::factory()->create(['name' => 'Kanji\'s Adventure']);
        $this->seed(AchievementsSeeder::class);
        $run = Run::factory()->for($game)->for($user)->create(['score' => 0, 'completed_at' => null]);
        Sanctum::actingAs($user);

        $this->postJson("/api/runs/{$run->id}/finish", $this->encryptRun([
            'run_id' => $run->id,
            'score' => 120000,
            'timestamp' => now()->timestamp,
            'replay' => null,
            'data' => ['wk' => 10, 'st' => 1000, 'gs' => 1000, 'mf' => 1000, 's4' => 4, 'bp' => 2],
            'ac' => 0,
        ]))->assertOk();

        $values = UserAchievementProgress::query()->with('achievement')->get()->pluck('current_value', 'achievement.key')->all();
        $this->assertSame(10, $values['witches']);
        $this->assertSame(1000, $values['steps']);
        $this->assertSame(1000, $values['gold_spent']);
        $this->assertSame(1000, $values['food']);
        $this->assertSame(4, $values['scrolls']);
        $this->assertSame(2, $values['bear_paws']);
        // Vade retro satanas, Marcheur, Dépensier, Survivaliste, Archimage, Grigri en doublon
        $this->assertSame(40 + 40 + 40 + 100 + 400 + 800, $user->fresh()->kado_points);
    }

    // what the game sends at its game over (drakhan.Game.gameOver), read by the rules of its achievements
    public function test_the_stats_of_a_run_of_drakhan_reach_its_achievements(): void
    {
        $this->setSettings(SiteSettings::class, ['achievements_enabled' => true]);
        $user = User::factory()->create(['kado_points' => 0]);
        $game = Game::factory()->create(['name' => 'Drakhan']);
        $this->seed(AchievementsSeeder::class);
        $run = Run::factory()->for($game)->for($user)->create(['score' => 0, 'completed_at' => null]);
        Sanctum::actingAs($user);

        $this->postJson("/api/runs/{$run->id}/finish", $this->encryptRun([
            'run_id' => $run->id,
            'score' => 90000,
            'timestamp' => now()->timestamp,
            'replay' => null,
            'data' => ['s' => 4, 'mc' => 6, 'nb' => 100, 'gb' => 25, 'nv' => 1],
            'ac' => 0,
        ]))->assertOk();

        $values = UserAchievementProgress::query()->with('achievement')->get()->pluck('current_value', 'achievement.key')->all();
        $this->assertSame(100, $values['black_balls']);
        $this->assertSame(8000, $values['board_points']);
        $this->assertSame(6, $values['combo']);
        $this->assertSame(1, $values['clear_board']);
        $this->assertSame(1, $values['navy_ball']);
        $this->assertSame(25, $values['black_group']);
        // Black listée, On fait table rase, Effet domino, Tout beau tout propre, Dernière couleur, Total blackout
        $this->assertSame(40 + 40 + 40 + 100 + 400 + 800, $user->fresh()->kado_points);
    }

    // what the game sends at its game over (elloninthedark.Hero.update), read by the rules of its achievements
    public function test_the_stats_of_a_run_of_ellon_in_the_dark_reach_its_achievements(): void
    {
        $this->setSettings(SiteSettings::class, ['achievements_enabled' => true]);
        $user = User::factory()->create(['kado_points' => 0]);
        $game = Game::factory()->create(['name' => 'Ellon In The Dark']);
        $this->seed(AchievementsSeeder::class);
        $run = Run::factory()->for($game)->for($user)->create(['score' => 0, 'completed_at' => null]);
        Sanctum::actingAs($user);

        $this->postJson("/api/runs/{$run->id}/finish", $this->encryptRun([
            'run_id' => $run->id,
            'score' => 80000,
            'timestamp' => now()->timestamp,
            'replay' => null,
            'data' => [
                'k' => [0, 0, 0, 0, 0, 0, 0, 0, 10, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0],
                'b' => [10, 11, 12, 10, 11],
                'd' => 30000,
                'w' => 1,
                't' => 3,
                'g' => 1,
                'h' => 1,
            ],
            'ac' => 0,
        ]))->assertOk();

        $values = UserAchievementProgress::query()->with('achievement')->get()->pluck('current_value', 'achievement.key')->all();
        $this->assertSame(10, $values['spiders']);
        $this->assertSame(5, $values['secondary_upgrades']);
        $this->assertSame(1, $values['weapon_level']);
        $this->assertSame(1, $values['gum']);
        $this->assertSame(3, $values['tentacles']);
        $this->assertSame(1, $values['charged_head']);
        // Menthe poivrée, Surplus militaire, Modèle de base, Gardez le sourire frais, Tentaculaire, Dans ta face !
        $this->assertSame(40 + 40 + 40 + 100 + 400 + 800, $user->fresh()->kado_points);
    }

    // what the game sends at its game over (invasion.Game.end), read by the rules of its achievements
    public function test_the_stats_of_a_run_of_invasion_reach_its_achievements(): void
    {
        $this->setSettings(SiteSettings::class, ['achievements_enabled' => true]);
        $user = User::factory()->create(['kado_points' => 0]);
        $game = Game::factory()->create(['name' => 'Invasion']);
        $this->seed(AchievementsSeeder::class);
        $run = Run::factory()->for($game)->for($user)->create(['score' => 0, 'completed_at' => null]);
        Sanctum::actingAs($user);

        $this->postJson("/api/runs/{$run->id}/finish", $this->encryptRun([
            'run_id' => $run->id,
            'score' => 20000,
            'timestamp' => now()->timestamp,
            'replay' => null,
            'data' => [
                'l' => 1,
                's' => 10,
                'k' => [20, 5, 3],
                'm' => [0, 0, 0],
                'g' => [15],
                'ak' => 16,
                'al' => 16,
                'gc' => 3,
                'ab' => 5,
                'co' => 0,
                'fc' => 1,
                'sym' => 1,
            ],
            'ac' => 0,
        ]))->assertOk();

        $values = UserAchievementProgress::query()->with('achievement')->get()->pluck('current_value', 'achievement.key')->all();
        $this->assertSame(28, $values['monsters_killed']);
        $this->assertSame(3, $values['orange_monsters']);
        $this->assertSame(3, $values['orange_in_one_game']);
        $this->assertSame(0, $values['score_without_orange']);
        $this->assertSame(1, $values['clear_board']);
        $this->assertSame(16, $values['big_kill']);
        $this->assertSame(16, $values['big_loss']);
        $this->assertSame(1, $values['imperfect']);
        $this->assertSame(3, $values['triple_jackpot']);
        $this->assertSame(1, $values['besieged']);
        $this->assertSame(1, $values['good_student']);
        $this->assertSame(1, $values['four_corners']);
        $this->assertSame(1, $values['symmetry']);
        // Orange pressée + Presseur confirmé, Ménage de printemps, Attaque hexadécimale, Défaite hexadécimale,
        // L'imparfait, Triple jackpot, Assiégés, Bon élève, 4 à la suite, Maître de la symétrie
        $this->assertSame(40 + 200 + 100 + 400 + 400 + 800 + 100 + 100 + 400 + 800 + 800, $user->fresh()->kado_points);
    }

    // what the game sends at its game over (crepuscud.Game.initGameOver), read by the rules of its achievements
    public function test_the_stats_of_a_run_of_crepuscud_reach_its_achievements(): void
    {
        $this->setSettings(SiteSettings::class, ['achievements_enabled' => true]);
        $user = User::factory()->create(['kado_points' => 0]);
        $game = Game::factory()->create(['name' => 'Crepuscud']);
        $this->seed(AchievementsSeeder::class);
        $run = Run::factory()->for($game)->for($user)->create(['score' => 0, 'completed_at' => null]);
        Sanctum::actingAs($user);

        $this->postJson("/api/runs/{$run->id}/finish", $this->encryptRun([
            'run_id' => $run->id,
            'score' => 200000,
            'timestamp' => now()->timestamp,
            'replay' => null,
            'data' => [
                'md' => 500,
                'mu' => 500,
                'me' => 7,
                'gl' => 3,
                'mg' => 1,
                'rb' => 1,
            ],
            'ac' => 0,
        ]))->assertOk();

        $values = UserAchievementProgress::query()->with('achievement')->get()->pluck('current_value', 'achievement.key')->all();
        $this->assertSame(500, $values['missiles_destroyed']);
        $this->assertSame(500, $values['ammo_used']);
        $this->assertSame(7, $values['missiles_in_one_explosion']);
        $this->assertSame(1, $values['machine_gun']);
        $this->assertSame(1, $values['surgical_strike']);
        $this->assertSame(1, $values['rainbow']);
        // Tirailleur, Canonnier, Cinq/Six/Sept en un, Machine Gun, Frappe chirurgicale, Feux d'artifice
        $this->assertSame(40 + 40 + 40 + 200 + 400 + 100 + 400 + 800, $user->fresh()->kado_points);
    }

    // what the game sends at its game over (cosmocrash.Game.gameOver), read by the rules of its achievements
    public function test_the_stats_of_a_run_of_cosmo_crash_reach_its_achievements(): void
    {
        $this->setSettings(SiteSettings::class, ['achievements_enabled' => true]);
        $user = User::factory()->create(['kado_points' => 0]);
        $game = Game::factory()->create(['name' => 'Cosmo Crash']);
        $this->seed(AchievementsSeeder::class);
        $run = Run::factory()->for($game)->for($user)->create(['score' => 0, 'completed_at' => null]);
        Sanctum::actingAs($user);

        $this->postJson("/api/runs/{$run->id}/finish", $this->encryptRun([
            'run_id' => $run->id,
            'score' => 120000,
            'timestamp' => now()->timestamp,
            'replay' => null,
            'data' => [
                'l' => 8,
                'a' => 1000,
                'f' => 1,
                'v' => 1,
                'e' => 1,
            ],
            'ac' => 0,
        ]))->assertOk();

        $values = UserAchievementProgress::query()->with('achievement')->get()->pluck('current_value', 'achievement.key')->all();
        $this->assertSame(8, $values['shuttle_launches']);
        $this->assertSame(1000, $values['total_astronauts']);
        $this->assertSame(8, $values['shuttles_one_game']);
        $this->assertSame(1, $values['out_of_fuel']);
        $this->assertSame(1, $values['vip']);
        $this->assertSame(1, $values['full_shuttle']);
        // Blablacar aérien, Baïkonour, Surchargé, VIP, Va chez Total !
        $this->assertSame(40 + 40 + 100 + 400 + 800, $user->fresh()->kado_points);
    }

    // what the game sends at its game over (flushee.Game.nextMove), read by the rules of its achievements
    public function test_the_stats_of_a_run_of_flushee_reach_its_achievements(): void
    {
        $this->setSettings(SiteSettings::class, ['achievements_enabled' => true]);
        $user = User::factory()->create(['kado_points' => 0]);
        $game = Game::factory()->create(['name' => 'Flushee']);
        $this->seed(AchievementsSeeder::class);
        $run = Run::factory()->for($game)->for($user)->create(['score' => 0, 'completed_at' => null]);
        Sanctum::actingAs($user);

        $this->postJson("/api/runs/{$run->id}/finish", $this->encryptRun([
            'run_id' => $run->id,
            'score' => 48000,
            'timestamp' => now()->timestamp,
            'replay' => null,
            'data' => [
                'n' => 5,
                's' => [0, 2000, 0, 0, 0],
                't' => [1, 2, 1, 1, 1],
                'a' => 100,
                'tk' => 10,
                'vi' => 12,
                'po' => 4,
                'bg' => 8,
            ],
            'ac' => 0,
        ]))->assertOk();

        $values = UserAchievementProgress::query()->with('achievement')->get()->pluck('current_value', 'achievement.key')->all();
        $this->assertSame(100, $values['total_animals_eliminated']);
        $this->assertSame(10, $values['total_tokens_grabbed']);
        $this->assertSame(2000, $values['combo_points']);
        $this->assertSame(12, $values['violet_animals']);
        $this->assertSame(4, $values['apples_row']);
        $this->assertSame(8, $values['big_group']);
        // Chasseur en herbe, Encore un p'tit coup, Joli coup, Invasion de monstres, Gratuité, Tarif groupé
        $this->assertSame(40 + 40 + 40 + 100 + 400 + 800, $user->fresh()->kado_points);
    }

    public function test_only_the_player_of_a_run_finishes_it(): void
    {
        $run = Run::factory()->create(['score' => 0, 'completed_at' => null]);
        Sanctum::actingAs(User::factory()->create());

        $this->postJson("/api/runs/{$run->id}/finish", $this->encryptRun([
            'run_id' => $run->id,
            'score' => 150,
            'timestamp' => now()->timestamp,
            'replay' => null,
            'data' => [],
            'ac' => 0,
        ]))->assertNotFound();

        $this->assertNull($run->fresh()->completed_at);
    }

    public function test_the_players_to_beat_are_the_players_with_a_run_above_the_score(): void
    {
        $game = Game::factory()->create();
        $period = Period::factory()->create();
        $inPeriod = fn () => Run::factory()->for($game)->state(['period_id' => $period->id]);
        // a player above with two runs, a player above, a player below, a cheated run above, another period
        $above = User::factory()->create();
        $inPeriod()->for($above)->create(['score' => 50]);
        $inPeriod()->for($above)->create(['score' => 60]);
        $inPeriod()->create(['score' => 30]);
        $inPeriod()->create(['score' => 5]);
        $inPeriod()->create(['score' => 99, 'is_cheat' => true]);
        Run::factory()->for($game)->create(['score' => 99]);
        $run = $inPeriod()->create(['score' => null, 'completed_at' => null]);

        Sanctum::actingAs($run->user);
        $this->postJson("/api/runs/{$run->id}/finish", $this->encryptRun([
            'run_id' => $run->id,
            'score' => 10,
            'timestamp' => now()->timestamp,
            'replay' => null,
            'data' => [],
            'ac' => 0,
        ]))->assertOk()->assertJsonPath('data.people_to_beat', 2);
    }

    public function test_a_star_reached_by_two_runs_is_counted_once(): void
    {
        $user = User::factory()->create();
        $game = Game::factory()->create(['stars' => [10, 20, 30, 40]]);
        $period = Period::factory()->create();
        $runs = Run::factory()->count(2)->for($user)->for($game)->create(['period_id' => $period->id, 'score' => 25]);

        $runs->each(fn (Run $run) => $run->update(['score' => null, 'completed_at' => null]));

        $runs->each(fn (Run $run) => app(RunOutcome::class)->finish($run, ['run_id' => $run->id, 'score' => 25, 'timestamp' => now()->timestamp]));

        $this->assertSame(2, GamePeriodStar::where('user_id', $user->id)->count());
        $stars = $user->stars()->where('period_id', $period->id)->sole();
        $this->assertSame([1, 1, 0, 0], [$stars->green_stars, $stars->orange_stars, $stars->red_stars, $stars->purple_stars]);
    }

    public function test_the_promotions_are_computed_again_only_after_a_new_best_score(): void
    {
        $user = User::factory()->create();
        $game = Game::factory()->create();
        $period = Period::factory()->create();
        Run::factory()->for($user)->for($game)->create(['period_id' => $period->id, 'score' => 100]);
        $key = "promotions_{$game->id}_{$period->id}";
        $finish = function (int $score) use ($user, $game, $period) {
            $run = Run::factory()->for($user)->for($game)->create(['period_id' => $period->id, 'score' => null, 'completed_at' => null]);
            Sanctum::actingAs($user);
            $this->postJson("/api/runs/{$run->id}/finish", $this->encryptRun([
                'run_id' => $run->id,
                'score' => $score,
                'timestamp' => now()->timestamp,
                'replay' => null,
                'data' => [],
                'ac' => 0,
            ]))->assertOk();
        };

        cache()->put($key, 'cached');
        $finish(50);
        $this->assertSame('cached', cache()->get($key));

        $finish(150);
        $this->assertNull(cache()->get($key));
    }

    private function finishWithReplay(Run $run, string $replay, int $antiCheat = 0): Run
    {
        Sanctum::actingAs($run->user);
        $this->postJson("/api/runs/{$run->id}/finish", $this->encryptRun([
            'run_id' => $run->id,
            'score' => 10,
            'timestamp' => now()->timestamp,
            'replay' => $replay,
            'data' => [],
            'ac' => $antiCheat,
        ]))->assertOk();

        return $run->fresh();
    }

    public function test_the_hard_detections_of_the_game_mark_the_run_as_cheated_the_soft_ones_do_not(): void
    {
        $pending = fn () => Run::factory()->create(['score' => 0, 'completed_at' => null]);

        // code of the game replaced
        $run = $this->finishWithReplay($pending(), ReplayHeaderTest::BINARY_V4, 0x2 | 0x10);
        $this->assertTrue($run->is_cheat);
        $this->assertSame(0x12, $run->anticheat_flags);

        // a display object added by a script: for the review only
        $run = $this->finishWithReplay($pending(), ReplayHeaderTest::BINARY_V4, 0x10);
        $this->assertFalse($run->is_cheat);
        $this->assertSame(0x10, $run->anticheat_flags);
        $this->assertSame(421, $run->replay_frames);

        // the functions of the browser replaced, the inputs made by a script: ignored, but kept on the run
        $run = $this->finishWithReplay($pending(), ReplayHeaderTest::BINARY_V4, 0x40 | 0x80);
        $this->assertFalse($run->is_cheat);
        $this->assertSame(0xC0, $run->anticheat_flags);

        // ignored bits win over a strict setting
        $this->setSettings(AntiCheatSettings::class, ['soft_bits' => 0]);
        $this->assertFalse($this->finishWithReplay($pending(), ReplayHeaderTest::BINARY_V4, 0x80)->is_cheat);

        // no soft bit: any other bit marks the run
        $this->setSettings(AntiCheatSettings::class, ['soft_bits' => 0]);
        $this->assertTrue($this->finishWithReplay($pending(), ReplayHeaderTest::BINARY_V4, 0x10)->is_cheat);
    }

    public function test_a_replay_without_the_stirred_draws_is_flagged_outside_the_daily_game(): void
    {
        $this->setSettings(AntiCheatSettings::class, ['require_rng_stir' => true]);
        $pending = fn () => Run::factory()->create(['score' => 0, 'completed_at' => null]);

        $this->assertTrue($this->finishWithReplay($pending(), ReplayHeaderTest::replay(1))->is_cheat);
        $this->assertFalse($this->finishWithReplay($pending(), ReplayHeaderTest::replay(1 | 64))->is_cheat);
    }

    public function test_the_daily_game_is_not_stirred(): void
    {
        $this->setSettings(AntiCheatSettings::class, ['require_rng_stir' => true]);
        $game = Game::factory()->create();
        $daily = DailyGame::create(['day' => today(), 'game_id' => $game->id, 'seed' => 'daily', 'contract_score' => 0, 'contract_points' => 0]);
        $run = Run::factory()->for($game)->create(['score' => 0, 'completed_at' => null, 'daily_game_id' => $daily->id]);

        $this->assertFalse($this->finishWithReplay($run, ReplayHeaderTest::replay(1))->is_cheat);
    }

    public function test_a_replay_without_the_time_of_the_inputs_is_flagged_once_it_is_required(): void
    {
        $this->setSettings(AntiCheatSettings::class, ['require_rng_stir' => true, 'require_input_phases' => true]);
        $pending = fn () => Run::factory()->create(['score' => 0, 'completed_at' => null]);

        $this->assertTrue($this->finishWithReplay($pending(), ReplayHeaderTest::replay(1 | 64))->is_cheat);
        $this->assertTrue($this->finishWithReplay($pending(), ReplayHeaderTest::replay(1 | 64 | 128, 3))->is_cheat);
        $this->assertFalse($this->finishWithReplay($pending(), ReplayHeaderTest::replay(1 | 64 | 128, 4))->is_cheat);

        $this->setSettings(AntiCheatSettings::class, ['require_input_phases' => false]);
        $this->assertFalse($this->finishWithReplay($pending(), ReplayHeaderTest::replay(1 | 64))->is_cheat);
    }

    public function test_replays_without_the_stir_are_accepted_until_it_is_required(): void
    {
        $this->setSettings(AntiCheatSettings::class, ['require_rng_stir' => false]);
        $run = Run::factory()->create(['score' => 0, 'completed_at' => null]);

        $this->assertFalse($this->finishWithReplay($run, ReplayHeaderTest::replay(1))->is_cheat);
    }

    public function test_the_end_of_a_new_best_run_queues_its_verification(): void
    {
        Queue::fake();
        $this->setSettings(AntiCheatSettings::class, ['verifier_enabled' => true]);

        $run = $this->finishWithReplay(Run::factory()->create(['score' => 0, 'completed_at' => null]), ReplayHeaderTest::replay(1 | 64));

        Queue::assertPushed(VerifyRunReplay::class, fn ($job) => $job->runId === $run->id);
        $this->assertSame(RunVerification::PENDING, $run->verification);
    }

    public function test_a_run_that_unlocks_a_rewarded_level_is_verified_whatever_its_score(): void
    {
        Queue::fake();
        $this->setSettings(SiteSettings::class, ['achievements_enabled' => true]);
        $this->setSettings(AntiCheatSettings::class, ['verifier_enabled' => true, 'verifier_achievements' => true]);
        $game = Game::factory()->create(['name' => 'Bactery']);
        $this->seed(AchievementsSeeder::class);
        $user = User::factory()->create();
        $period = Period::factory()->create();
        Run::factory()->for($game)->for($user)->for($period)->create(['score' => 1000]);
        $finish = function (array $stats) use ($game, $user, $period) {
            $run = Run::factory()->for($game)->for($user)->for($period)->create(['score' => null, 'completed_at' => null, 'contract_score' => 0]);
            Sanctum::actingAs($user);
            $this->postJson("/api/runs/{$run->id}/finish", $this->encryptRun([
                'run_id' => $run->id,
                'score' => 1,
                'timestamp' => now()->timestamp,
                'replay' => null,
                'data' => $stats,
                'ac' => 0,
            ]))->assertOk();

            return $run;
        };

        // (the levels of few_bacteria and colored_marbles, then nothing new with the same stats)
        $unlocking = $finish(['k' => 90, 'm' => 5, 'w' => 5, 'b' => 0]);
        Queue::assertPushed(VerifyRunReplay::class, fn ($job) => $job->runId === $unlocking->id);
        $this->assertSame(RunVerification::PENDING, $unlocking->fresh()->verification);

        $nothingNew = $finish(['k' => 90, 'm' => 5, 'w' => 5, 'b' => 0]);
        Queue::assertNotPushed(VerifyRunReplay::class, fn ($job) => $job->runId === $nothingNew->id);

        // a level that gives a skin and no Kado points is rewarded too
        $game->achievements()->where('key', 'stones')->sole()->levels()->where('level', 1)->update(['reward' => 0, 'skin' => 'encre']);
        $skin = $finish(['k' => 0, 'm' => 25, 'w' => 70, 'b' => 5]);
        Queue::assertPushed(VerifyRunReplay::class, fn ($job) => $job->runId === $skin->id);
    }

    public function test_the_runs_that_unlock_a_level_are_not_verified_by_default(): void
    {
        Queue::fake();
        $this->setSettings(SiteSettings::class, ['achievements_enabled' => true]);
        $this->setSettings(AntiCheatSettings::class, ['verifier_enabled' => true]);
        $game = Game::factory()->create(['name' => 'Bactery']);
        $this->seed(AchievementsSeeder::class);
        $user = User::factory()->create();
        $period = Period::factory()->create();
        Run::factory()->for($game)->for($user)->for($period)->create(['score' => 1000]);
        $run = Run::factory()->for($game)->for($user)->for($period)->create(['score' => null, 'completed_at' => null, 'contract_score' => 0]);
        Sanctum::actingAs($user);

        $this->postJson("/api/runs/{$run->id}/finish", $this->encryptRun([
            'run_id' => $run->id,
            'score' => 1,
            'timestamp' => now()->timestamp,
            'replay' => null,
            'data' => ['k' => 85, 'm' => 5, 'w' => 5, 'b' => 5],
            'ac' => 0,
        ]))->assertOk();

        Queue::assertNotPushed(VerifyRunReplay::class);
    }

    public function test_a_replay_above_the_size_limit_is_refused(): void
    {
        $this->setSettings(ReplaySettings::class, ['max_length' => 100]);
        $run = Run::factory()->create(['score' => 0, 'completed_at' => null]);
        Sanctum::actingAs($run->user);
        $finish = fn (string $replay) => $this->postJson("/api/runs/{$run->id}/finish", $this->encryptRun([
            'run_id' => $run->id,
            'score' => 10,
            'timestamp' => now()->timestamp,
            'replay' => $replay,
            'data' => [],
            'ac' => 0,
        ]));

        $finish(str_repeat('A', 101))->assertStatus(400);
        $this->assertNull($run->fresh()->completed_at);
        $finish(str_repeat('A', 100))->assertOk();
    }

    public function test_a_payload_above_the_size_limit_is_refused_before_it_is_decrypted(): void
    {
        $this->setSettings(ReplaySettings::class, ['max_length' => 0]);
        $run = Run::factory()->create(['score' => 0, 'completed_at' => null]);
        Sanctum::actingAs($run->user);

        $this->postJson("/api/runs/{$run->id}/finish", ['payload' => str_repeat('A', 1_000_001), 'key' => 'key', 'sign' => 'sign'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['payload']);
    }

    public function test_the_ends_of_runs_are_throttled_apart_from_the_begins(): void
    {
        $run = Run::factory()->create(['score' => 0, 'completed_at' => null]);
        Sanctum::actingAs($run->user);
        $body = ['payload' => 'bad', 'key' => 'bad', 'sign' => 'bad'];

        for ($i = 0; $i < 30; $i++) {
            $this->postJson("/api/runs/{$run->id}/finish", $body)->assertStatus(400);
        }
        $this->postJson("/api/runs/{$run->id}/finish", $body)->assertStatus(429);
        // (refused by GamePolicy::view, the game has no bundle in the tests: not 429)
        $this->postJson("/api/runs/games/{$run->game_id}")->assertForbidden();
    }

    // a payload the server can't read is the fault of the client (400, not reported); one that can't be saved is reported,
    // the game still gets its 400. Another error is a 500: the game sends the run again later
    public function test_the_unexpected_errors_of_the_end_of_a_run_are_reported(): void
    {
        Exceptions::fake();
        $run = Run::factory()->create(['score' => 0, 'completed_at' => null]);
        Sanctum::actingAs($run->user);
        $body = $this->encryptRun([
            'run_id' => $run->id,
            'score' => 10,
            'timestamp' => now()->timestamp,
            'replay' => null,
            'data' => [],
            'ac' => 0,
        ]);

        $this->postJson("/api/runs/{$run->id}/finish", [...$body, 'sign' => base64_encode('forged')])
            ->assertStatus(400)
            ->assertJsonPath('message', 'Bad request.');
        Exceptions::assertNothingReported();

        $this->mock(Rankings::class)->shouldReceive('bestRun')->andThrow(new \RuntimeException('down'));
        $this->postJson("/api/runs/{$run->id}/finish", $body)->assertStatus(500);
        Exceptions::assertReported(fn (\RuntimeException $e) => $e->getMessage() === 'down');
        $this->assertNull($run->fresh()->completed_at);
        $this->forgetMock(Rankings::class);

        Run::saving(fn () => throw new \RuntimeException('boom'));
        $this->postJson("/api/runs/{$run->id}/finish", $body)
            ->assertStatus(400)
            ->assertJsonPath('message', 'Bad request.');
        Exceptions::assertReported(fn (\RuntimeException $e) => $e->getMessage() === 'boom');
    }

    public function test_an_error_of_the_clan_stops_nothing_once_the_run_is_saved(): void
    {
        Exceptions::fake();
        Queue::fake();
        $this->setSettings(AntiCheatSettings::class, ['verifier_enabled' => true]);
        $run = Run::factory()->create(['score' => 0, 'completed_at' => null]);
        $body = $this->encryptRun([
            'run_id' => $run->id,
            'score' => 999999,
            'timestamp' => now()->timestamp,
            'replay' => null,
            'data' => [],
            'ac' => 0,
        ]);
        $clanRuns = $this->mock(ClanRunService::class);
        $clanRuns->shouldReceive('isClanRun')->andReturnFalse();
        $clanRuns->shouldReceive('handleRunCompleted')->andThrow(new \RuntimeException('boom'));
        Sanctum::actingAs($run->user);

        $this->postJson("/api/runs/{$run->id}/finish", $body)->assertOk();

        Exceptions::assertReported(fn (\RuntimeException $e) => $e->getMessage() === 'boom');
        Queue::assertPushed(VerifyRunReplay::class, fn ($job) => $job->runId === $run->id);
    }

    public function test_an_error_of_the_stars_stops_nothing_once_the_run_is_saved(): void
    {
        Exceptions::fake();
        Queue::fake();
        $this->setSettings(AntiCheatSettings::class, ['verifier_enabled' => true]);
        $game = Game::factory()->create(['stars' => [10, 20, 30, 40]]);
        $run = Run::factory()->for($game)->for(Period::factory())->create(['score' => null, 'completed_at' => null]);
        $body = $this->encryptRun([
            'run_id' => $run->id,
            'score' => 25,
            'timestamp' => now()->timestamp,
            'replay' => null,
            'data' => [],
            'ac' => 0,
        ]);
        UserStar::creating(fn () => throw new \RuntimeException('boom'));
        Sanctum::actingAs($run->user);

        $this->postJson("/api/runs/{$run->id}/finish", $body)->assertOk();

        Exceptions::assertReported(fn (\RuntimeException $e) => $e->getMessage() === 'boom');
        $this->assertSame(25, $run->fresh()->score);
        Queue::assertPushed(VerifyRunReplay::class, fn ($job) => $job->runId === $run->id);
    }

    // a run saved with a score that nobody verifies if that stops the end of the run
    public function test_an_error_of_the_achievements_does_not_stop_the_verification_of_the_run(): void
    {
        Exceptions::fake();
        Queue::fake();
        $this->setSettings(AntiCheatSettings::class, ['verifier_enabled' => true]);
        $this->mock(AchievementService::class)->shouldReceive('handleGameRunCompleted')->andThrow(new \RuntimeException('boom'));
        $run = Run::factory()->create(['score' => 0, 'completed_at' => null]);
        Sanctum::actingAs($run->user);

        $this->postJson("/api/runs/{$run->id}/finish", $this->encryptRun([
            'run_id' => $run->id,
            'score' => 999999,
            'timestamp' => now()->timestamp,
            'replay' => null,
            'data' => [],
            'ac' => 0,
        ]))->assertOk()->assertJsonPath('data.achievement_updates', []);

        Exceptions::assertReported(fn (\RuntimeException $e) => $e->getMessage() === 'boom');
        Queue::assertPushed(VerifyRunReplay::class, fn ($job) => $job->runId === $run->id);
        Queue::assertPushed(EvaluateRunSuspicion::class, fn ($job) => $job->runId === $run->id);
        $this->assertSame(RunVerification::PENDING, $run->fresh()->verification);
    }
}
