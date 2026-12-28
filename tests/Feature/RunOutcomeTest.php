<?php

namespace Tests\Feature;

use App\Enums\AntiCheatBit;
use App\Enums\ClanActionType;
use App\Enums\ClanAttackStatus;
use App\Enums\KadoPointReason;
use App\Enums\RunVerification;
use App\Events\DailyScoresChanged;
use App\Jobs\VerifyRunReplay;
use App\Models\Clan;
use App\Models\ClanAction;
use App\Models\ClanAttack;
use App\Models\DailyGame;
use App\Models\Game;
use App\Models\GamePeriodStar;
use App\Models\Period;
use App\Models\Run;
use App\Models\User;
use App\Models\UserPoint;
use App\Services\AchievementService;
use App\Services\RunOutcome;
use App\Settings\AntiCheatSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\EnablesClans;
use Tests\Concerns\WithoutStarRewards;
use Tests\TestCase;

// what a run gives, taken back and given back (RunOutcome): its effect on the clan is taken back, never given back
class RunOutcomeTest extends TestCase
{
    use EnablesClans, RefreshDatabase, WithoutStarRewards;

    private RunOutcome $outcome;

    private Period $period;

    private User $player;

    private Game $game;

    protected function setUp(): void
    {
        parent::setUp();
        $this->outcome = app(RunOutcome::class);
        $this->period = Period::factory()->create(['start_at' => now()->subDay()->startOfDay(), 'end_at' => now()->addDays(12)->endOfDay()]);
        $this->player = User::factory()->create(['kado_points' => 0]);
        $this->game = Game::factory()->create(['stars' => [10, 20, 30, 40]]);
    }

    // a run of 25 (stars 0 and 1) that beat a contract of 50 points
    private function finished(int $antiCheat = 0): Run
    {
        $run = Run::factory()->for($this->player)->for($this->game)->for($this->period)
            ->create(['score' => null, 'completed_at' => null, 'contract_score' => 20, 'contract_points' => 50]);
        $this->outcome->finish($run, ['run_id' => $run->id, 'score' => 25, 'timestamp' => now()->timestamp, 'ac' => $antiCheat]);

        return $run->fresh();
    }

    private function stars(): array
    {
        return GamePeriodStar::query()->where('user_id', $this->player->id)->orderBy('star')->pluck('star')->all();
    }

    private function attackOf(Run $run): ClanAttack
    {
        $defenders = Clan::factory()->withLeader(User::factory()->create())->create();
        $attackers = Clan::factory()->withLeader($this->player)->create();

        return ClanAttack::query()->create([
            'period_id' => $this->period->id, 'game_id' => $this->game->id, 'attacker_clan_id' => $attackers->id,
            'attacker_user_id' => $this->player->id, 'defender_clan_id' => $defenders->id, 'score' => 25,
            'expires_at' => now()->addHours(6), 'run_id' => $run->id, 'status' => ClanAttackStatus::ACTIVE,
        ]);
    }

    public function test_a_finished_run_gives_its_contract_and_its_stars(): void
    {
        $this->finished();

        $this->assertSame(50, $this->player->fresh()->kado_points);
        $this->assertSame([0, 1], $this->stars());
    }

    public function test_a_deleted_run_takes_back_its_attack_and_a_restored_one_does_not_launch_it_again(): void
    {
        $run = $this->finished();
        $attack = $this->attackOf($run);

        $this->outcome->delete($run);

        $this->assertSame(ClanAttackStatus::CANCELLED, $attack->fresh()->status);
        $this->assertSame(0, $this->player->fresh()->kado_points);
        $this->assertSame([], $this->stars());

        $this->outcome->restore($run->fresh());

        $this->assertSame(ClanAttackStatus::CANCELLED, $attack->fresh()->status);
        $this->assertSame(50, $this->player->fresh()->kado_points);
        $this->assertSame([0, 1], $this->stars());
    }

    public function test_a_run_deleted_for_good_takes_back_its_attack_first(): void
    {
        $run = $this->finished();
        $attack = $this->attackOf($run);

        $this->outcome->delete($run, force: true);

        $this->assertNull(Run::withTrashed()->find($run->id));
        $this->assertSame(ClanAttackStatus::CANCELLED, $attack->fresh()->status);
        $this->assertSame(0, $this->player->fresh()->kado_points);
    }

    public function test_a_cheat_cleared_gives_back_the_contract_and_the_stars_but_not_the_attack(): void
    {
        $run = $this->finished();
        $attack = $this->attackOf($run);
        $this->outcome->markCheated($run);
        $this->assertSame([0, []], [$this->player->fresh()->kado_points, $this->stars()]);

        $this->assertTrue($this->outcome->clearCheat($run->fresh()));
        $this->assertFalse($this->outcome->clearCheat($run->fresh()));

        $this->assertFalse($run->fresh()->is_cheat);
        $this->assertSame(50, $this->player->fresh()->kado_points);
        $this->assertSame([0, 1], $this->stars());
        $this->assertSame(ClanAttackStatus::CANCELLED, $attack->fresh()->status);
        $this->assertSame([50, -50, 50], UserPoint::query()->orderBy('id')->pluck('delta')->all());
        $this->assertSame(KadoPointReason::RESTORED_RUN->value, UserPoint::query()->latest('id')->value('reason'));
    }

    // a cheat cleared on a deleted run: it counts again (points, achievements) once restored only
    public function test_a_cheat_cleared_on_a_deleted_run_gives_back_nothing_until_it_is_restored(): void
    {
        $run = $this->finished();
        $this->outcome->markCheated($run);
        $this->outcome->delete($run->fresh());
        $achievements = $this->spy(AchievementService::class);
        $outcome = app(RunOutcome::class);

        $this->assertTrue($outcome->clearCheat(Run::withTrashed()->findOrFail($run->id)));
        $this->assertSame([0, []], [$this->player->fresh()->kado_points, $this->stars()]);
        $achievements->shouldNotHaveReceived('handleGameRunCompleted');

        $outcome->restore(Run::withTrashed()->findOrFail($run->id));
        $this->assertSame([50, [0, 1]], [$this->player->fresh()->kado_points, $this->stars()]);
        $achievements->shouldHaveReceived('handleGameRunCompleted')->once();
    }

    // cheated from its end (a hard detection of the game): never paid, its contract is paid once cleared
    public function test_a_run_cheated_from_its_end_is_paid_its_contract_once_cleared(): void
    {
        $run = $this->finished(AntiCheatBit::hardCases()[0]->value);
        $this->assertTrue($run->is_cheat);
        $this->assertSame(0, $this->player->fresh()->kado_points);

        $this->outcome->clearCheat($run);

        $this->assertSame(50, $this->player->fresh()->kado_points);
        $this->assertSame([KadoPointReason::CONTRACT_COMPLETED->value], UserPoint::query()->pluck('reason')->all());
    }

    // the top 10 of the daily game ranks the players by their best run: 10 runs of one player above it leave it 2nd
    public function test_a_daily_run_in_the_top_10_of_the_players_tells_the_daily_scores(): void
    {
        $daily = DailyGame::query()->create(['day' => now()->toDateString(), 'game_id' => $this->game->id, 'seed' => 's', 'contract_score' => 0, 'contract_points' => 0]);
        $other = User::factory()->create();
        Run::factory()->count(10)->for($other)->for($this->game)->for($this->period)->create(['daily_game_id' => $daily->id, 'score' => 100]);
        $run = Run::factory()->for($this->player)->for($this->game)->for($this->period)
            ->create(['daily_game_id' => $daily->id, 'score' => null, 'completed_at' => null]);
        Event::fake([DailyScoresChanged::class]);

        $this->outcome->finish($run, ['run_id' => $run->id, 'score' => 50, 'timestamp' => now()->timestamp]);

        Event::assertDispatched(DailyScoresChanged::class);
    }

    // the score is sent by the game: the replay of a run that counts is played again on the server (VerifyRunReplay)
    private function verified(int $score, int $contractScore = 0, ?\Closure $before = null): bool
    {
        $run = Run::factory()->for($this->player)->for($this->game)->for($this->period)
            ->create(['score' => null, 'completed_at' => null, 'contract_score' => $contractScore, 'contract_points' => 1]);
        if ($before) {
            $before($run);
        }
        $this->outcome->finish($run, ['run_id' => $run->id, 'score' => $score, 'timestamp' => now()->timestamp]);

        return $run->fresh()->verification === RunVerification::PENDING;
    }

    public function test_only_the_runs_that_count_are_verified_when_the_verifier_is_on(): void
    {
        Queue::fake();
        Run::factory()->for($this->player)->for($this->game)->for($this->period)->create(['score' => 80]);

        $this->setSettings(AntiCheatSettings::class, ['verifier_enabled' => false]);
        $this->assertFalse($this->verified(100));

        $this->setSettings(AntiCheatSettings::class, ['verifier_enabled' => true]);
        // a best of the player (100 now), a contract
        $this->assertTrue($this->verified(120));
        $this->assertFalse($this->verified(50));
        $this->assertTrue($this->verified(50, contractScore: 40));
        Queue::assertPushed(VerifyRunReplay::class, 2);
    }

    // its score counts for the clan even below the best of the player
    public function test_a_run_of_the_clan_is_verified_even_below_the_best_of_the_player(): void
    {
        Queue::fake();
        $this->setSettings(AntiCheatSettings::class, ['verifier_enabled' => true]);
        Run::factory()->for($this->player)->for($this->game)->for($this->period)->create(['score' => 500]);
        $clan = Clan::factory()->withLeader($this->player)->create();

        $this->assertFalse($this->verified(10));
        $this->assertTrue($this->verified(10, before: fn (Run $run) => ClanAction::query()->create([
            'user_id' => $this->player->id, 'clan_id' => $clan->id, 'game_id' => $this->game->id, 'type' => ClanActionType::MISSION, 'run_id' => $run->id,
        ])));
    }
}
