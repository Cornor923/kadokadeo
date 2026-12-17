<?php

namespace App\Services;

use App\Enums\ClanActionType;
use App\Enums\KadoPointReason;
use App\Events\ClanUpdated;
use App\Events\UserCountersChanged;
use App\Events\UserRefresh;
use App\Exceptions\ClanException;
use App\Exceptions\NoPlayLeftException;
use App\Exceptions\NotEnoughKadoPointsException;
use App\Models\Clan;
use App\Models\ClanAction;
use App\Models\ClanGameTransfer;
use App\Models\User;
use App\Settings\ClanSettings;
use App\Settings\SiteSettings;
use App\Support\Realtime;
use Illuminate\Support\Facades\DB;

/**
 * The « parties » of the players, the rights to start a run: the games of the day (users.kado_games, given again at
 * midnight, unlimited when SiteSettings::$games_per_day is 0), the free attack games of the day of the clans
 * (clan_attack_games) and the paid clan games (clan_games, bought by packs with Kado points, ClanSettings::$game_packs:
 * their owner uses them or gives them to his clan, whose leader and right hands distribute them to the members; the free
 * games of the day can't be given). A run of a mission step is free, an attack or a defense takes a free attack game,
 * else a paid clan game, any other run a game of the day.
 *
 * The only writer of these counters: each change tells the menus of the player (UserCountersChanged).
 */
class PlayRights
{
    // the counters of a player (the admin adjusts them, UserForm shows them read-only)
    public const COUNTERS = ['kado_games', 'clan_games', 'clan_attack_games'];

    public function __construct(private readonly ClanService $clanService, private readonly KadoLedger $ledger) {}

    // a game of the day left (none needed with unlimited games)
    public function canPlay(User $user): bool
    {
        return app(SiteSettings::class)->games_per_day <= 0 || $user->kado_games > 0;
    }

    // an attack game of the day or a paid clan game left: an attack or a defense can be asked
    public function canPlayClanRun(User $user): bool
    {
        $user = $user->fresh();

        return $user->clan_attack_games > 0 || $user->clan_games > 0;
    }

    // what a run costs, taken in one query (two runs begun at once can't both take the last game), or refused with
    // NoPlayLeftException before anything is taken
    public function charge(User $user, ?ClanAction $action): void
    {
        $paid = match ($action?->type) {
            ClanActionType::MISSION => true,
            ClanActionType::ATTACK, ClanActionType::DEFENSE => $this->take($user, 'clan_attack_games') || $this->take($user, 'clan_games'),
            // unlimited games: the counter goes down to 0 and the runs go on
            null => $this->take($user, 'kado_games') || app(SiteSettings::class)->games_per_day <= 0,
        };
        if (!$paid) {
            throw new NoPlayLeftException($action ? __('server.runs.no_clan_games_left') : __('server.runs.no_games_left'));
        }
    }

    // the games of the day of every player, given again (at midnight)
    public function grantDaily(): void
    {
        User::query()->update($this->dailyCounters());
        // every player (one event for all): his games of the day
        Realtime::send(new UserRefresh());
    }

    // the games of the day of a new player
    public function grantFirst(User $user): void
    {
        $user->forceFill($this->dailyCounters());
    }

    /**
     * @return array<int, int> [games => Kado points]
     */
    public function packs(): array
    {
        return app(ClanSettings::class)->gamePacks();
    }

    public function buy(User $user, int $count): void
    {
        $price = $this->packs()[$count] ?? throw new ClanException(__('server.clans.games.unknown_pack'));

        DB::transaction(function () use ($user, $count, $price) {
            try {
                $this->ledger->spend($user, $price, KadoPointReason::CLAN_GAMES_PURCHASE, ['clan_games', $count]);
            } catch (NotEnoughKadoPointsException) {
                throw new ClanException(__('server.clans.games.not_enough_points'));
            }
            $this->add($user, 'clan_games', $count);
        });
    }

    // games bought by the player, given to his clan
    public function donate(User $user, Clan $clan, int $count): void
    {
        $this->clanService->assertMember($user, $clan);

        DB::transaction(function () use ($user, $clan, $count) {
            if ($count < 1 || !$this->take($user, 'clan_games', $count)) {
                throw new ClanException(__('server.clans.games.not_enough_to_give'));
            }

            Clan::query()->whereKey($clan->id)->increment('clan_games', $count);
            $clan->gameTransfers()->create(['type' => ClanGameTransfer::DONATION, 'from_user_id' => $user->id, 'count' => $count]);
            // (the games of the clan, the page « Parties de clan » of the managers)
            Realtime::send(new ClanUpdated($clan->id, [ClanUpdated::CLAN]));
        });
    }

    // games of the clan, given to a member by the leader or a right hand
    public function distribute(User $manager, Clan $clan, User $member, int $count): void
    {
        $this->clanService->assertManager($manager, $clan);
        $this->clanService->assertMember($member, $clan);

        DB::transaction(function () use ($manager, $clan, $member, $count) {
            $clan = Clan::query()->lockForUpdate()->findOrFail($clan->id);
            if ($count < 1 || $clan->clan_games < $count) {
                throw new ClanException(__('server.clans.games.clan_not_enough'));
            }

            $clan->decrement('clan_games', $count);
            $this->add($member, 'clan_games', $count);
            Realtime::send(new ClanUpdated($clan->id, [ClanUpdated::CLAN]));
            $clan->gameTransfers()->create([
                'type' => ClanGameTransfer::DISTRIBUTION,
                'from_user_id' => $manager->id,
                'to_user_id' => $member->id,
                'count' => $count,
            ]);
        });
    }

    /**
     * Games given (or taken back) by an admin, added to the counters of the moment (COUNTERS => delta). A counter never
     * goes below 0: nothing is changed then and false is returned.
     */
    public function adjust(User $user, array $deltas): bool
    {
        $deltas = array_filter(array_intersect_key(array_map('intval', $deltas), array_flip(self::COUNTERS)));
        if (!$deltas) {
            return true;
        }

        $query = User::query()->whereKey($user->id);
        foreach ($deltas as $column => $delta) {
            if ($delta < 0) {
                $query->where($column, '>=', -$delta);
            }
        }

        $changed = $query->toBase()->incrementEach($deltas, ['updated_at' => now()]) > 0;
        if ($changed) {
            Realtime::send(new UserCountersChanged($user->id));
        }

        return $changed;
    }

    private function dailyCounters(): array
    {
        return [
            'kado_games' => app(SiteSettings::class)->games_per_day,
            // the attacks and the defenses of the clans have their own games
            'clan_attack_games' => app(ClanSettings::class)->attack_games_per_day,
        ];
    }

    // $count of a counter taken in one query, only while the player has them
    private function take(User $user, string $counter, int $count = 1): bool
    {
        $taken = User::query()->whereKey($user->id)->where($counter, '>=', $count)->decrement($counter, $count) > 0;
        if ($taken) {
            Realtime::send(new UserCountersChanged($user->id));
        }

        return $taken;
    }

    private function add(User $user, string $counter, int $count): void
    {
        User::query()->whereKey($user->id)->increment($counter, $count);
        Realtime::send(new UserCountersChanged($user->id));
    }
}
