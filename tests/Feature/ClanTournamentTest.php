<?php

namespace Tests\Feature;

use App\Enums\ClanAttackStatus;
use App\Enums\ClanRole;
use App\Models\Clan;
use App\Models\ClanAttack;
use App\Models\ClanPeriodScore;
use App\Models\Game;
use App\Models\Period;
use App\Models\User;
use App\Services\ClanService;
use App\Services\ClanTournament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\EnablesClans;
use Tests\TestCase;

// the tournament of the clans (ClanTournament): its scores, its one ranking order, and who leads a clan
class ClanTournamentTest extends TestCase
{
    use EnablesClans, RefreshDatabase;

    private function period(): Period
    {
        return Period::factory()->create(['start_at' => now()->subDay()->startOfDay(), 'end_at' => now()->addDays(12)->endOfDay()]);
    }

    private function expiredAttack(Period $period, Clan $attacker, Clan $defender): ClanAttack
    {
        return ClanAttack::query()->create([
            'period_id' => $period->id, 'game_id' => Game::factory()->create()->id, 'attacker_clan_id' => $attacker->id,
            'attacker_user_id' => $attacker->leader_id, 'defender_clan_id' => $defender->id, 'score' => 100,
            'status' => ClanAttackStatus::ACTIVE, 'expires_at' => now()->subMinute(),
        ]);
    }

    // the page of a clan gives their points to its attacks over: the attacks of the other clans wait for the command
    public function test_a_clan_page_resolves_the_attacks_of_that_clan_only(): void
    {
        $period = $this->period();
        [$shown, $target, $other, $otherTarget] = Clan::factory()->count(4)->withLeader()->create();
        $mine = $this->expiredAttack($period, $shown, $target);
        $theirs = $this->expiredAttack($period, $other, $otherTarget);
        Sanctum::actingAs(User::factory()->create());

        $this->getJson("/api/clans/{$shown->id}/status")->assertOk();

        $this->assertSame(ClanAttackStatus::WON, $mine->fresh()->status);
        $this->assertSame(ClanAttackStatus::ACTIVE, $theirs->fresh()->status);
    }

    // the ranks paid at the close are those of the ranking of the pages (a tie: the oldest clan first), the clans without
    // points are not ranked
    public function test_the_close_freezes_the_ranks_of_the_ranking(): void
    {
        $period = $this->period();
        [$old, $young, $idle] = Clan::factory()->count(3)->withLeader()->create();
        foreach ([$young, $old] as $clan) {
            ClanPeriodScore::query()->create(['clan_id' => $clan->id, 'period_id' => $period->id, 'war_score' => 10, 'mission_score' => 0]);
        }
        $tournament = app(ClanTournament::class);

        $tournament->freezeRanks($period);

        $ranks = ClanPeriodScore::query()->get()->keyBy('clan_id');
        $this->assertSame([1, 2], [$ranks[$old->id]->war_rank, $ranks[$young->id]->war_rank]);
        $this->assertNull($ranks[$old->id]->mission_rank);
        $this->assertSame([$old->id, $young->id, $idle->id], $tournament->ranking($period)->pluck('clans.id')->all());
        $this->assertSame(1, $tournament->rankOf($old, $period));
    }

    // the leader is clans.leader_id only: given by the admin to a right hand, the role of its row is not read
    public function test_the_leader_is_read_from_the_clan_only(): void
    {
        $this->period();
        $clan = Clan::factory()->withLeader()->create();
        $former = User::query()->find($clan->leader_id);
        $rightHand = User::factory()->create();
        $clan->members()->create(['user_id' => $rightHand->id, 'role' => ClanRole::RIGHT_HAND]);

        $clan->update(['leader_id' => $rightHand->id]);

        $clans = app(ClanService::class);
        $this->assertSame(ClanRole::LEADER, $clans->roleOf($rightHand, $clan));
        $this->assertSame(ClanRole::MEMBER, $clans->roleOf($former, $clan));
        Sanctum::actingAs($rightHand);
        $members = collect($this->getJson("/api/clans/{$clan->id}/members")->assertOk()->json('data'))->keyBy('user.etwin_id');
        $this->assertSame([true, 'leader'], [$members[$rightHand->etwin_id]['is_leader'], $members[$rightHand->etwin_id]['role']]);
        $this->assertSame([false, 'member'], [$members[$former->etwin_id]['is_leader'], $members[$former->etwin_id]['role']]);
    }
}
