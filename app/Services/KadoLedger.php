<?php

namespace App\Services;

use App\Enums\KadoPointReason;
use App\Events\UserCountersChanged;
use App\Exceptions\NotEnoughKadoPointsException;
use App\Models\User;
use App\Models\UserPoint;
use App\Support\Realtime;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * The only writer of the Kado points of the players: the balance (users.kado_points) and its history (user_points,
 * one row by change, with its reason and its source). Each change locks the player, writes both, and tells his menus
 * once committed (UserCountersChanged). A User given is updated too (its kado_points). Apart from that, wipe puts every
 * player back to 0 at once (no event).
 *
 * A source is the model the points come from (a run, a promotion...), or [type, id] for what is not one (a theme).
 * Amounts are positive; 0 changes nothing and returns null.
 */
class KadoLedger
{
    // points earned; a reason paid once (KadoPointReason::isOnce) gives nothing more for the same source and returns
    // the row that paid it
    public function credit(User|int $user, int $amount, KadoPointReason $reason, Model|array $source, ?int $periodId = null): ?UserPoint
    {
        return $this->write($user, $amount, $reason, $source, $periodId);
    }

    // points taken back (an achievement lost, an admin): the balance may go below 0
    public function debit(User|int $user, int $amount, KadoPointReason $reason, Model|array $source, ?int $periodId = null): ?UserPoint
    {
        return $this->write($user, -$amount, $reason, $source, $periodId);
    }

    // points paid by the player: refused above his balance (NotEnoughKadoPointsException, nothing written)
    public function spend(User|int $user, int $price, KadoPointReason $reason, Model|array $source, ?int $periodId = null): ?UserPoint
    {
        return $this->write($user, -$price, $reason, $source, $periodId, mustAfford: true);
    }

    // whether the player has the price (a page shows it before he pays; spend checks it again)
    public function canAfford(User|int $user, int $price): bool
    {
        return $price <= (int) User::query()->whereKey($this->id($user))->value('kado_points');
    }

    // what a source gave the player brought to $owed (0: all of it taken back), with $up for what is given and $down for
    // what is taken. Called again, it changes nothing more. Returns the change
    public function settle(User|int $user, Model|array $source, int $owed, KadoPointReason $up, KadoPointReason $down, ?int $periodId = null): int
    {
        return DB::transaction(function () use ($user, $source, $owed, $up, $down, $periodId) {
            $this->lock($user);
            $change = $owed - $this->net($user, $source);
            if ($change > 0) {
                $this->write($user, $change, $up, $source, $periodId);
            } elseif ($change < 0) {
                $this->write($user, $change, $down, $source, $periodId);
            }

            return $change;
        });
    }

    // every player back to 0 points, the history deleted (« Réinitialiser ligues et points Kado »). What was paid once
    // by source is forgotten with it: a source paid before is paid again (a run whose cheat is cleared). The pages show
    // the new balance at their next load (no UserCountersChanged: one by player)
    public function wipe(): void
    {
        // every player locked first (no WHERE: a change running now is waited for, its row then seen by the delete)
        User::query()->toBase()->update(['kado_points' => 0]);
        UserPoint::query()->delete();
    }

    // the sum of the rows of a source for the player (of these reasons only when given)
    public function net(User|int $user, Model|array $source, ?array $reasons = null): int
    {
        [$type, $id] = $this->source($source);

        return (int) UserPoint::query()
            ->where('user_id', $this->id($user))
            ->where('source_type', $type)
            ->where('source_id', $id)
            ->when($reasons, fn ($query) => $query->whereIn('reason', array_map(fn (KadoPointReason $r) => $r->value, $reasons)))
            ->sum('delta');
    }

    private function write(User|int $user, int $delta, KadoPointReason $reason, Model|array $source, ?int $periodId, bool $mustAfford = false): ?UserPoint
    {
        // (a free purchase is still refused below 0 points)
        if ($delta === 0 && !$mustAfford) {
            return null;
        }
        [$type, $id] = $this->source($source);

        return DB::transaction(function () use ($user, $delta, $reason, $type, $id, $periodId, $mustAfford) {
            $balance = $this->lock($user);
            if ($mustAfford && $balance < -$delta) {
                throw new NotEnoughKadoPointsException(-$delta, $balance);
            }
            if ($delta === 0) {
                return null;
            }
            if ($delta > 0 && $reason->isOnce()) {
                $paid = UserPoint::query()
                    ->where('user_id', $this->id($user))
                    ->where('reason', $reason->value)
                    ->where('source_type', $type)
                    ->where('source_id', $id)
                    ->first();
                if ($paid) {
                    return $paid;
                }
            }

            User::query()->whereKey($this->id($user))->increment('kado_points', $delta);
            $row = UserPoint::query()->create([
                'user_id' => $this->id($user),
                'period_id' => $periodId,
                'delta' => $delta,
                'reason' => $reason->value,
                'source_type' => $type,
                'source_id' => $id,
            ]);
            if ($user instanceof User) {
                $user->setAttribute('kado_points', $balance + $delta);
                $user->syncOriginalAttribute('kado_points');
            }
            Realtime::send(new UserCountersChanged($this->id($user)));

            return $row;
        });
    }

    // the player locked until the end of the transaction: his balance of then
    private function lock(User|int $user): int
    {
        return (int) User::query()->whereKey($this->id($user))->lockForUpdate()->value('kado_points');
    }

    private function id(User|int $user): int
    {
        return $user instanceof User ? $user->id : $user;
    }

    /** @return array{0: string, 1: string} */
    private function source(Model|array $source): array
    {
        return $source instanceof Model
            ? [$source::class, (string) $source->getKey()]
            : [$source[0], (string) $source[1]];
    }
}
