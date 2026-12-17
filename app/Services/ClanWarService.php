<?php

namespace App\Services;

use App\Enums\ClanActionType;
use App\Enums\ClanAttackStatus;
use App\Enums\ClanCombatRole;
use App\Events\ClanToast;
use App\Events\ClanUpdated;
use App\Exceptions\ClanException;
use App\Models\Clan;
use App\Models\ClanAction;
use App\Models\ClanAttack;
use App\Models\ClanWar;
use App\Models\Game;
use App\Models\Period;
use App\Models\Run;
use App\Models\User;
use App\Settings\ClanSettings;
use App\Support\Realtime;
use Illuminate\Support\Facades\DB;

// the attacks and defenses of the clans: the score of an attack must be beaten by the attacked clan within
// ClanSettings::$attack_hours, otherwise the attacker wins points and the defender loses as many. A repelled attack costs
// nothing to the attacker. One attack at a time by player (two for an "Attaquant"), as many received as can be. Both
// clans see the changes at once (App\Events\ClanUpdated), the defenders a toast for a defense won (App\Events\ClanToast).
class ClanWarService
{
    // a clan run asked but not begun after this time is forgotten by the runs begun elsewhere than on its page
    // (ClanRunService::pendingAction, pageAction)
    public const ACTION_TTL_MINUTES = 15;

    // the wars a clan can declare at the same time
    public const MAX_WARS = 3;

    public function __construct(
        private readonly ClanService $clanService,
        private readonly MessageService $messageService,
        private readonly PlayRights $playRights,
        private readonly ClanTournament $tournament,
    ) {}

    // ---------------------------------------------------------------- wars

    // "Déclarer la guerre": the clan of the leader or the right hand shows the target to its members (the "Statut" of both
    // clans) until the end of the period (endWarsOf). Nothing else changes: any clan can still be attacked.
    public function declareWar(User $user, Clan $target): ClanWar
    {
        $clan = $this->clanService->clanOf($user);
        if (!$clan) {
            throw new ClanException(__('server.clans.war.no_clan'));
        }
        $this->clanService->assertManager($user, $clan);
        if ($clan->id === $target->id) {
            throw new ClanException(__('server.clans.war.cannot_declare_on_own'));
        }

        return DB::transaction(function () use ($user, $clan, $target) {
            // (two managers at the same time: the 3 wars at most stay true)
            Clan::query()->lockForUpdate()->find($clan->id);
            $existing = ClanWar::query()->where('clan_id', $clan->id)->where('target_clan_id', $target->id)->first();
            if ($existing) {
                return $existing;
            }
            if (ClanWar::query()->where('clan_id', $clan->id)->count() >= self::MAX_WARS) {
                throw new ClanException(__('server.clans.war.too_many_wars', ['max' => self::MAX_WARS]));
            }

            $war = ClanWar::query()->create([
                'clan_id' => $clan->id,
                'target_clan_id' => $target->id,
                'declared_by_user_id' => $user->id,
            ]);
            ClanUpdated::send([$clan->id, $target->id], [ClanUpdated::STATUS]);

            return $war;
        });
    }

    // "Faire la paix": the war declared by the clan of the player ends
    public function endWar(User $user, Clan $target): void
    {
        $clan = $this->clanService->clanOf($user);
        if (!$clan) {
            throw new ClanException(__('server.clans.war.no_clan'));
        }
        $this->clanService->assertManager($user, $clan);

        if (ClanWar::query()->where('clan_id', $clan->id)->where('target_clan_id', $target->id)->delete() > 0) {
            ClanUpdated::send([$clan->id, $target->id], [ClanUpdated::STATUS]);
        }
    }

    // the wars declared by the clan and against it, the newest first
    public function warsOf(Clan $clan)
    {
        return ClanWar::query()
            ->with('clan:id,name', 'targetClan:id,name')
            ->where(fn ($query) => $query->where('clan_id', $clan->id)->orWhere('target_clan_id', $clan->id))
            ->latest('id')
            ->get();
    }

    // an attack game of the day or a paid clan game (taken when the run begins, PlayRights::charge)
    private function assertClanGame(User $user): void
    {
        if (!$this->playRights->canPlayClanRun($user)) {
            throw new ClanException(__('server.clans.war.no_attack_games'));
        }
    }

    // the last ClanSettings::$attack_hours of the period: no new attack nor improvement (which gives the whole time again),
    // it would end after the period, whose attacks still running are cancelled (cancelUnfinished). Checked when it is
    // asked and again when its run begins (ClanRunService::closedWarReason, pendingAction)
    public function attacksClosed(Period $period): bool
    {
        return now()->gte($period->end_at->copy()->subHours(app(ClanSettings::class)->attack_hours));
    }

    public function startAttack(User $user, Clan $defender, Game $game): ClanAction
    {
        $period = $this->clanService->assertPeriod();
        if ($this->attacksClosed($period)) {
            throw new ClanException(__('server.clans.war.attacks_closed'));
        }
        $clan = $this->clanService->clanOf($user);
        if (!$clan) {
            throw new ClanException(__('server.clans.war.needs_a_clan'));
        }
        if ($clan->id === $defender->id) {
            throw new ClanException(__('server.clans.war.cannot_attack_own'));
        }
        if (!$game->is_active) {
            throw new ClanException(__('server.clans.war.game_unavailable'));
        }
        $attackerScore = $this->tournament->warScore($clan, $period);
        $defenderScore = $this->tournament->warScore($defender, $period);
        if ($this->tournament->isProtected($attackerScore, $defenderScore)) {
            throw new ClanException(__('server.clans.war.protected'));
        }

        return DB::transaction(function () use ($user, $clan, $defender, $game) {
            // the player locked: two attacks asked at the same time are counted one after the other (the attack asked
            // before and not begun is forgotten, the one begun counts)
            User::query()->lockForUpdate()->find($user->id);
            $this->clanService->forgetUnplayedActions($user);
            $this->assertClanGame($user);
            if ($this->runningAttacksCount($user) >= $this->maxAttacks($user, $clan)) {
                throw new ClanException(__('server.clans.war.max_attacks_with_hint'));
            }

            return ClanAction::query()->create([
                'clan_id' => $clan->id,
                'user_id' => $user->id,
                'game_id' => $game->id,
                'type' => ClanActionType::ATTACK,
                'defender_clan_id' => $defender->id,
            ]);
        });
    }

    // the attacker, still in the clan of the attack (a member who left or was excluded no longer acts for it)
    private function isAttacker(User $user, ClanAttack $attack): bool
    {
        return $attack->attacker_user_id === $user->id && $this->clanService->clanOf($user)?->id === $attack->attacker_clan_id;
    }

    // a new run on the game of his attack: its score replaces the score of the attack only if it is higher
    public function startImprovement(User $user, ClanAttack $attack): ClanAction
    {
        $this->resolveExpired();
        $attack->refresh();
        if (!$this->isAttacker($user, $attack)) {
            throw new ClanException(__('server.clans.war.attacker_only'));
        }
        if ($attack->status !== ClanAttackStatus::ACTIVE) {
            throw new ClanException(__('server.clans.war.attack_over'));
        }
        if ($this->attacksClosed($attack->period)) {
            throw new ClanException(__('server.clans.war.attacks_closed'));
        }
        $this->clanService->forgetUnplayedActions($user);
        $this->assertClanGame($user);

        return ClanAction::query()->create([
            'clan_id' => $attack->attacker_clan_id,
            'user_id' => $user->id,
            'game_id' => $attack->game_id,
            'type' => ClanActionType::ATTACK,
            'defender_clan_id' => $attack->defender_clan_id,
            'clan_attack_id' => $attack->id,
        ]);
    }

    public function startDefense(User $user, ClanAttack $attack): ClanAction
    {
        $this->resolveExpired();
        $attack->refresh();

        $clan = $this->clanService->clanOf($user);
        if (!$clan || $clan->id !== $attack->defender_clan_id) {
            throw new ClanException(__('server.clans.war.defenders_only'));
        }
        if ($attack->status !== ClanAttackStatus::ACTIVE) {
            throw new ClanException(__('server.clans.war.attack_over'));
        }
        $this->clanService->forgetUnplayedActions($user);
        $this->assertClanGame($user);
        // a "Défenseur" defends while he attacks
        if ($this->runningAttacksCount($user) > 0 && $this->clanService->combatRoleOf($user, $clan) !== ClanCombatRole::DEFENDER) {
            throw new ClanException(__('server.clans.war.cannot_defend_while_attacking'));
        }

        return ClanAction::query()->create([
            'clan_id' => $clan->id,
            'user_id' => $user->id,
            'game_id' => $attack->game_id,
            'type' => ClanActionType::DEFENSE,
            'clan_attack_id' => $attack->id,
        ]);
    }

    // "Je m'en occupe": a member of the attacked clan says he will beat the score later. Any member can take the place,
    // the one who reserved can give it up (only an information for the clan).
    public function reserveDefense(User $user, ClanAttack $attack): void
    {
        $clan = $this->clanService->clanOf($user);
        if (!$clan || $clan->id !== $attack->defender_clan_id) {
            throw new ClanException(__('server.clans.war.defenders_only_booking'));
        }
        if ($attack->status !== ClanAttackStatus::ACTIVE || $attack->expires_at->isPast()) {
            throw new ClanException(__('server.clans.war.attack_over'));
        }

        $attack->update($attack->reserved_by_user_id === $user->id
            ? ['reserved_by_user_id' => null, 'reserved_at' => null]
            : ['reserved_by_user_id' => $user->id, 'reserved_at' => now()]);
        ClanUpdated::send([$attack->defender_clan_id], [ClanUpdated::STATUS]);
    }

    // its attacker, or the leader and the right hands of the attacking clan (any attack of the clan, even of a member gone
    // since: the attacker is told by a private message). The run played is not given back.
    public function cancelAttack(User $user, ClanAttack $attack): void
    {
        $isAttacker = $this->isAttacker($user, $attack);
        $role = $isAttacker ? null : $this->clanService->roleOf($user, $attack->attackerClan);
        if (!$isAttacker && !$role?->canManage()) {
            throw new ClanException(__('server.clans.war.cancel_not_allowed'));
        }

        $attack = DB::transaction(function () use ($attack) {
            $attack = ClanAttack::query()->lockForUpdate()->findOrFail($attack->id);
            if ($attack->status !== ClanAttackStatus::ACTIVE) {
                throw new ClanException(__('server.clans.war.attack_over'));
            }

            $attack->update(['status' => ClanAttackStatus::CANCELLED, 'resolved_at' => now()]);
            $this->attackChanged($attack);

            return $attack;
        });

        if ($attack->attacker_user_id !== $user->id) {
            // written once, in French, for another player: not in the language of the one who cancels
            $this->messageService->system(
                $attack->attacker_user_id,
                'Attaque annulée',
                "{$user->display_name} ({$role?->getLabel('fr')}) a annulé votre attaque contre le clan {$attack->defenderClan->name} "
                ."sur {$attack->game->name} ({$attack->score} pts).",
            );
        }
    }

    // the score of the attack run becomes the attack
    public function completeAttack(ClanAction $action, Run $run): string
    {
        if ($action->clan_attack_id) {
            return $this->completeImprovement($action, $run);
        }

        $period = $run->period ?? $this->clanService->currentPeriod();
        // the period ended during the run: the tournament started again
        if (!$period || $period->isOver()) {
            return 'too_late';
        }

        DB::transaction(function () use ($action, $run, $period) {
            $attack = ClanAttack::query()->create([
                'period_id' => $period->id,
                'game_id' => $run->game_id,
                'attacker_clan_id' => $action->clan_id,
                'attacker_user_id' => $action->user_id,
                'defender_clan_id' => $action->defender_clan_id,
                'run_id' => $run->id,
                'score' => $run->score,
                'status' => ClanAttackStatus::ACTIVE,
                'expires_at' => now()->addHours(app(ClanSettings::class)->attack_hours),
            ]);
            $this->tournament->attackLaunched($attack);
            $this->attackChanged($attack);
        });

        return 'launched';
    }

    // a higher score replaces the score of the attack, and the defenders have the whole time again to beat it
    private function completeImprovement(ClanAction $action, Run $run): string
    {
        return DB::transaction(function () use ($action, $run) {
            $attack = ClanAttack::query()->lockForUpdate()->findOrFail($action->clan_attack_id);
            if ($attack->status !== ClanAttackStatus::ACTIVE || $attack->expires_at->isPast()) {
                return 'too_late';
            }
            if ($run->score <= $attack->score) {
                return 'not_improved';
            }

            $attack->update([
                'score' => $run->score,
                'run_id' => $run->id,
                'expires_at' => now()->addHours(app(ClanSettings::class)->attack_hours),
            ]);
            $this->attackChanged($attack);

            return 'improved';
        });
    }

    // the attack is repelled when its score is beaten before its end
    public function completeDefense(ClanAction $action, Run $run): string
    {
        return DB::transaction(function () use ($action, $run) {
            $attack = ClanAttack::query()->lockForUpdate()->findOrFail($action->clan_attack_id);
            $score = $run->score;

            $this->tournament->defenseTried($action->clan_id, $action->user_id, $attack->period_id);

            if ($attack->status !== ClanAttackStatus::ACTIVE || $attack->expires_at->isPast()) {
                return 'too_late';
            }
            if ($score <= $attack->score) {
                return 'failed';
            }

            $saved = $this->tournament->attackRepelled($attack, $action->user_id);
            $attack->update([
                'status' => ClanAttackStatus::REPELLED,
                'defender_user_id' => $action->user_id,
                'defense_run_id' => $run->id,
                // the points of the defender in the ranking of his clan (the scores of the clans do not change)
                'points' => $saved,
                'resolved_at' => now(),
            ]);
            $this->attackChanged($attack);
            $defender = User::query()->find($action->user_id);
            if ($defender && $attack->game) {
                Realtime::send(ClanToast::defenseRepelled($action->clan_id, $defender, $attack->game, (int) $score));
            }

            return 'repelled';
        });
    }

    // a run found cheated or deleted after it counted (RunOutcome::markCheated / delete): its attack still waiting for a defense is
    // cancelled, its defense undone (the attack waits again for a defense, or is won by the attacker once its time is
    // over: resolveExpired). An attack already won stays (an admin decides)
    public function revertRun(Run $run): void
    {
        DB::transaction(function () use ($run) {
            $cancelled = ClanAttack::query()->where('run_id', $run->id)->where('status', ClanAttackStatus::ACTIVE)->get();
            ClanAttack::query()
                ->whereKey($cancelled->modelKeys())
                ->update(['status' => ClanAttackStatus::CANCELLED, 'resolved_at' => now()]);
            $cancelled->each(fn (ClanAttack $attack) => $this->attackChanged($attack));

            $defended = ClanAttack::query()
                ->where('defense_run_id', $run->id)
                ->where('status', ClanAttackStatus::REPELLED)
                ->lockForUpdate()
                ->get();
            foreach ($defended as $attack) {
                $this->tournament->repelUndone($attack);
                $attack->update([
                    'status' => ClanAttackStatus::ACTIVE,
                    'defender_user_id' => null,
                    'defense_run_id' => null,
                    'points' => 0,
                    'resolved_at' => null,
                ]);
                $this->attackChanged($attack);
            }
        });
    }

    // the attacks of a closed period still waiting for a defense count for nothing: the scores start again from 0
    public function cancelUnfinished(Period $period): void
    {
        ClanAttack::query()
            ->active()
            ->where('period_id', $period->id)
            ->update(['status' => ClanAttackStatus::CANCELLED, 'resolved_at' => now()]);
    }

    // the wars end with the period (declared before its end only: closePeriod can run again once the next period started)
    public function endWarsOf(Period $period): void
    {
        ClanWar::query()->where('created_at', '<=', $period->end_at)->delete();
    }

    // the attacks not repelled in time are won: all of them (every 5 minutes, kado:clans:resolve-attacks), or those of a
    // clan before a page shows it
    public function resolveExpired(?Clan $clan = null): int
    {
        $count = 0;
        $attackIds = ClanAttack::query()->active()->where('expires_at', '<=', now())
            ->when($clan, fn ($query) => $query->where(fn ($q) => $q->where('attacker_clan_id', $clan->id)->orWhere('defender_clan_id', $clan->id)))
            ->pluck('id');
        foreach ($attackIds as $attackId) {
            DB::transaction(function () use ($attackId, &$count) {
                $attack = ClanAttack::query()->lockForUpdate()->find($attackId);
                if (!$attack || $attack->status !== ClanAttackStatus::ACTIVE) {
                    return;
                }

                $points = $this->tournament->attackWon($attack);
                $attack->update(['status' => ClanAttackStatus::WON, 'points' => $points, 'resolved_at' => now()]);
                $this->attackChanged($attack);
                $count++;
            });
        }

        return $count;
    }

    // the attacker and the defender see it (their status, their history)
    private function attackChanged(ClanAttack $attack): void
    {
        ClanUpdated::send([$attack->attacker_clan_id, $attack->defender_clan_id], [ClanUpdated::STATUS, ClanUpdated::HISTORY]);
    }

    // his attacks waiting for a defense, and the new attack runs he is playing: whatever their length, until they end or he
    // cancels them (« Annuler la partie », ClanRunService::cancel); the end of the period cancels them too
    public function runningAttacksCount(User $user): int
    {
        return ClanAttack::query()->active()->where('attacker_user_id', $user->id)->count()
            + ClanAction::query()
                ->where('user_id', $user->id)
                ->where('type', ClanActionType::ATTACK)
                ->whereNull('clan_attack_id')
                ->whereNotNull('run_id')
                ->whereNull('completed_at')
                ->count();
    }

    // two for an "Attaquant", one for the others
    public function maxAttacks(User $user, Clan $clan): int
    {
        return $this->clanService->combatRoleOf($user, $clan) === ClanCombatRole::ATTACKER ? 2 : 1;
    }
}
