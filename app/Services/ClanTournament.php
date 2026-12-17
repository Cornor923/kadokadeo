<?php

namespace App\Services;

use App\Enums\ClanBonusType;
use App\Models\Clan;
use App\Models\ClanAttack;
use App\Models\ClanBonus;
use App\Models\ClanMemberStat;
use App\Models\ClanMission;
use App\Models\ClanPeriodScore;
use App\Models\Period;
use App\Settings\ClanSettings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The tournament of the clans in a period (« Tournoi des clans »): the scores of the clans (attacks, missions), the
 * stats of their members (« Performance »), and the one order of its two rankings (score, then the oldest clan first).
 * The attacks (ClanWarService) and the missions (ClanMissionService) tell it what happened, it writes the scores: each
 * event is called inside the transaction of its caller, the attack or the mission locked.
 */
class ClanTournament
{
    public const RANKINGS = ['war' => 'war_score', 'missions' => 'mission_score'];

    // ---------------------------------------------------------------- scores

    // what the pages show, without creating it (0 everywhere when the clan did not play yet)
    public function existingScore(Clan $clan, Period $period): ?ClanPeriodScore
    {
        return ClanPeriodScore::query()->where('clan_id', $clan->id)->where('period_id', $period->id)->first();
    }

    // created the first time the clan plays in the period, with the options given to every clan (ClanSettings::$starting_bonuses)
    public function score(Clan $clan, Period $period): ClanPeriodScore
    {
        $score = ClanPeriodScore::query()->firstOrCreate(['clan_id' => $clan->id, 'period_id' => $period->id]);
        if (!$score->wasRecentlyCreated) {
            return $score;
        }

        if (!$period->isOver()) {
            $settings = app(ClanSettings::class);
            foreach (ClanBonusType::cases() as $type) {
                for ($i = 0; $i < $settings->startingBonuses($type); $i++) {
                    ClanBonus::query()->create(['clan_id' => $clan->id, 'period_id' => $period->id, 'type' => $type]);
                }
            }
        }

        // (the default values of the columns)
        return $score->refresh();
    }

    public function warScore(Clan $clan, Period $period): int
    {
        return (int) ($this->existingScore($clan, $period)->war_score ?? 0);
    }

    public function memberStat(int $clanId, int $userId, int $periodId): ClanMemberStat
    {
        $stat = ClanMemberStat::query()->firstOrCreate(['clan_id' => $clanId, 'user_id' => $userId, 'period_id' => $periodId]);

        return $stat->wasRecentlyCreated ? $stat->refresh() : $stat;
    }

    // max points against a clan with as many points or more, one less by palier (protection_range / max points) the
    // defender has below the attacker, at least 1
    public function attackPoints(int $attackerScore, int $defenderScore): int
    {
        $settings = app(ClanSettings::class);
        $max = $settings->attack_max_points;
        $palier = max(1, $settings->protection_range / max(1, $max));
        $below = max(0, $attackerScore - $defenderScore);

        return max(1, $max - (int) ceil($below / $palier));
    }

    public function isProtected(int $attackerScore, int $defenderScore): bool
    {
        return abs($attackerScore - $defenderScore) > app(ClanSettings::class)->protection_range;
    }

    // ---------------------------------------------------------------- attacks

    public function attackLaunched(ClanAttack $attack): void
    {
        $this->memberStat($attack->attacker_clan_id, $attack->attacker_user_id, $attack->period_id)->increment('attacks');
    }

    // not repelled in time: its points go from the defender to the attacker. Returns them
    public function attackWon(ClanAttack $attack): int
    {
        $period = $attack->period;
        // both scores locked (in the order of their ids: two attacks between the same clans resolved together), then read
        // again: the points and the score of the defender computed from the true scores
        $scoreIds = [$this->score($attack->attackerClan, $period)->id, $this->score($attack->defenderClan, $period)->id];
        $scores = ClanPeriodScore::query()->whereKey($scoreIds)->orderBy('id')->lockForUpdate()->get()->keyBy('clan_id');
        $attackerScore = $scores->get($attack->attacker_clan_id);
        $defenderScore = $scores->get($attack->defender_clan_id);
        $points = $this->attackPoints($attackerScore->war_score, $defenderScore->war_score);

        $attackerScore->increment('war_score', $points);
        $attackerScore->increment('attacks_won');
        $defenderScore->update(['war_score' => max(0, $defenderScore->war_score - $points)]);
        $defenderScore->increment('attacks_lost');
        $stat = $this->memberStat($attack->attacker_clan_id, $attack->attacker_user_id, $period->id);
        $stat->increment('attacks_won');
        $stat->increment('performance', $points);

        return $points;
    }

    // a defense played, repelled or not
    public function defenseTried(int $clanId, int $userId, int $periodId): void
    {
        $this->memberStat($clanId, $userId, $periodId)->increment('defenses');
    }

    // the points the attack would have taken, saved by the defender: they go to his « Performance » only (the scores of
    // the clans do not change). Returns them
    public function attackRepelled(ClanAttack $attack, int $defenderUserId): int
    {
        $period = $attack->period;
        $saved = $this->attackPoints($this->score($attack->attackerClan, $period)->war_score, $this->score($attack->defenderClan, $period)->war_score);
        $this->score($attack->defenderClan, $period)->increment('defenses_won');
        $stat = $this->memberStat($attack->defender_clan_id, $defenderUserId, $period->id);
        $stat->increment('defenses_won');
        $stat->increment('performance', $saved);

        return $saved;
    }

    // the defense of a run found cheated or deleted (the attack is still repelled: its defender and its points)
    public function repelUndone(ClanAttack $attack): void
    {
        $this->decrement($this->score($attack->defenderClan, $attack->period), 'defenses_won', 1);
        $stat = $this->memberStat($attack->defender_clan_id, $attack->defender_user_id, $attack->period_id);
        $this->decrement($stat, 'defenses_won', 1);
        $this->decrement($stat, 'performance', (int) $attack->points);
    }

    // ---------------------------------------------------------------- missions

    public function stepCompleted(ClanMission $mission, int $userId): void
    {
        $this->memberStat($mission->clan_id, $userId, $mission->period_id)->increment('mission_steps');
    }

    public function stepUndone(ClanMission $mission, int $userId): void
    {
        $stat = ClanMemberStat::query()->where(['clan_id' => $mission->clan_id, 'user_id' => $userId, 'period_id' => $mission->period_id])->first();
        if ($stat) {
            $this->decrement($stat, 'mission_steps', 1);
        }
    }

    public function missionCompleted(ClanMission $mission, int $points): void
    {
        $score = $this->score($mission->clan, $mission->period);
        $score->increment('mission_score', $points);
        $score->increment('missions_completed');
    }

    // 1 point lost by step not completed, minus one (never below 0). Returns the points lost
    public function missionFailed(ClanMission $mission, int $missedSteps): int
    {
        $score = $this->score($mission->clan, $mission->period);
        $lost = min($score->mission_score, max(0, $missedSteps - 1));
        $score->decrement('mission_score', $lost);

        return $lost;
    }

    // ---------------------------------------------------------------- rankings

    /**
     * The clans with their scores of the period (0 without any), best first: by score, then the oldest clan first.
     *
     * @param  'war'|'missions'  $ranking
     */
    public function ranking(Period $period, string $ranking = 'war'): Builder
    {
        return $this->withScores($period)
            ->select('clans.*')
            ->selectRaw('COALESCE(clan_period_scores.war_score, 0) as war_score')
            ->selectRaw('COALESCE(clan_period_scores.mission_score, 0) as mission_score')
            ->selectRaw('COALESCE(clan_period_scores.attacks_won, 0) as attacks_won')
            ->selectRaw('COALESCE(clan_period_scores.defenses_won, 0) as defenses_won')
            ->selectRaw('COALESCE(clan_period_scores.missions_completed, 0) as missions_completed')
            ->orderByRaw($this->order($ranking))
            ->orderBy('clans.id');
    }

    /**
     * The ranks of these clans in the whole ranking, in one query.
     *
     * @param  array<int, int>  $clanIds
     * @param  'war'|'missions'  $ranking
     * @return Collection<int, int> by clan id
     */
    public function ranksOf(array $clanIds, Period $period, string $ranking = 'war'): Collection
    {
        $ranked = $this->withScores($period)
            ->select('clans.id')
            ->selectRaw("ROW_NUMBER() OVER (ORDER BY {$this->order($ranking)}, clans.id) as position");

        return DB::query()->fromSub($ranked, 'ranked')->whereIn('id', $clanIds)->pluck('position', 'id')->map(fn ($rank) => (int) $rank);
    }

    /** @param  'war'|'missions'  $ranking */
    public function rankOf(Clan $clan, Period $period, string $ranking = 'war'): int
    {
        return $this->ranksOf([$clan->id], $period, $ranking)->get($clan->id, 0);
    }

    // the ranks of the end of the period (war_rank, mission_rank), from which the clans are paid: only the clans that scored
    public function freezeRanks(Period $period): void
    {
        foreach (self::RANKINGS as $ranking => $column) {
            $clanIds = ClanPeriodScore::query()->where('period_id', $period->id)->where($column, '>', 0)->pluck('clan_id')->all();
            foreach ($this->ranksOf($clanIds, $period, $ranking) as $clanId => $rank) {
                ClanPeriodScore::query()->where('period_id', $period->id)->where('clan_id', $clanId)
                    ->update([$ranking === 'war' ? 'war_rank' : 'mission_rank' => $rank]);
            }
        }
    }

    private function withScores(Period $period): Builder
    {
        return Clan::query()->leftJoin('clan_period_scores', function ($join) use ($period) {
            $join->on('clan_period_scores.clan_id', '=', 'clans.id')->where('clan_period_scores.period_id', '=', $period->id);
        });
    }

    private function order(string $ranking): string
    {
        $column = self::RANKINGS[$ranking] ?? throw new \InvalidArgumentException("Unknown ranking {$ranking}");

        return "COALESCE(clan_period_scores.{$column}, 0) DESC";
    }

    // (never below 0)
    private function decrement(Model $row, string $column, int $amount): void
    {
        if ($amount > 0) {
            $row->newQuery()->whereKey($row->getKey())->where($column, '>=', $amount)->decrement($column, $amount);
        }
    }
}
