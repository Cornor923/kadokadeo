<?php

namespace App\Services;

use App\Enums\KadoPointReason;
use App\Enums\SkinOrigin;
use App\Exceptions\NotEnoughKadoPointsException;
use App\Exceptions\SkinException;
use App\Models\AchievementLevel;
use App\Models\User;
use App\Models\UserAchievementProgress;
use App\Models\UserSkin;
use App\Settings\SkinSettings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The skins of the names of the players: the catalogue is config kado.skins, its sale App\Settings\SkinSettings. A skin
 * is owned while one of its origins is left (user_skins: bought, given by a level of an achievement or by an admin); the
 * player wears one or none (users.skin). A skin withdrawn from the catalogue keeps its rows, but it is no longer owned,
 * worn nor shown.
 *
 * The only writer of both: each change locks the player. A User given is updated too (its skin, its kado_points). The
 * rules a player did not respect are SkinException, with the message to show him.
 */
class SkinService
{
    public function __construct(private readonly KadoLedger $ledger, private readonly NotificationService $notifications) {}

    /**
     * The names of the skins in the admin, by key, in the order of the catalogue. The site has them in its own language
     * (t(`skin.${key}`)): the API only gives the keys.
     *
     * @return array<string, string>
     */
    public static function adminNames(): array
    {
        $names = once(fn (): array => json_decode(file_get_contents(resource_path('lang/fr/site.json')), true)['skin']);

        return collect(config('kado.skins'))->map(fn (array $skin, string $key): string => $names[$key] ?? $key)->all();
    }

    // (its key once withdrawn from the catalogue)
    public static function adminName(string $skin): string
    {
        return self::adminNames()[$skin] ?? $skin;
    }

    // the skin to show for a users.skin, null for none: skins turned off, or withdrawn from the catalogue
    public function shown(?string $skin): ?string
    {
        return $skin !== null && $this->exists($skin) && $this->settings()->enabled ? $skin : null;
    }

    /**
     * The players of a ranking kept in cache, with the skin each one wears now: one query for all of them.
     *
     * @param  array<int, array<string, mixed>>  $players  each with its user: ['etwin_id' => string, ...]
     * @return array<int, array<string, mixed>>
     */
    public function dress(array $players): array
    {
        $skins = $players !== [] && $this->settings()->enabled
            ? User::query()->whereIn('etwin_id', array_column(array_column($players, 'user'), 'etwin_id'))->whereNotNull('skin')->pluck('skin', 'etwin_id')
            : collect();

        return array_map(function (array $player) use ($skins) {
            $player['user']['skin'] = $this->shown($skins->get($player['user']['etwin_id']));

            return $player;
        }, $players);
    }

    /**
     * @return list<string> in the order of the catalogue
     */
    public function ownedBy(User $user): array
    {
        $owned = UserSkin::query()->where('user_id', $user->id)->whereNull('revoked_at')->distinct()->pluck('skin')->all();

        return array_values(array_intersect(array_keys(config('kado.skins')), $owned));
    }

    public function owns(User $user, string $skin): bool
    {
        return $this->exists($skin) && $this->origins($user, $skin)->exists();
    }

    // paid with Kado points, and worn at once; refused when the price is no longer the one he was shown (null: not checked)
    public function buy(User $user, string $skin, ?int $shownPrice = null): void
    {
        $this->assertEnabled();
        if (!$this->settings()->isForSale($skin)) {
            throw new SkinException(__('server.skins.not_for_sale'));
        }
        $price = $this->settings()->price($skin);
        if ($shownPrice !== null && $shownPrice !== $price) {
            throw new SkinException(__('server.skins.price_changed'));
        }

        DB::transaction(function () use ($user, $skin, $price) {
            $this->lock($user);
            if ($this->owns($user, $skin)) {
                throw new SkinException(__('server.skins.already_owned'));
            }
            try {
                $this->ledger->spend($user, $price, KadoPointReason::SKIN_PURCHASE, ['skin', $skin]);
            } catch (NotEnoughKadoPointsException) {
                throw new SkinException(__('server.skins.not_enough_points'));
            }
            $this->addOrigin($user, $skin, SkinOrigin::PURCHASE);
            $this->wear($user, $skin);
        });
    }

    public function equip(User $user, string $skin): void
    {
        $this->assertEnabled();

        DB::transaction(function () use ($user, $skin) {
            $this->lock($user);
            if (!$this->owns($user, $skin)) {
                throw new SkinException(__('server.skins.not_owned'));
            }
            $this->wear($user, $skin);
        });
    }

    public function unequip(User $user): void
    {
        $this->wear($user, null);
    }

    /**
     * A skin given by an admin or by a level of an achievement, not worn: the player is told of it ($notify), unless he had
     * it already or the skins are turned off. Once by source: false when nothing was given (again, or no such skin: a level
     * may still name a skin withdrawn from the catalogue).
     */
    public function grant(User $user, string $skin, User|AchievementLevel $source, bool $notify = true): bool
    {
        if (!$this->exists($skin)) {
            return false;
        }

        return DB::transaction(function () use ($user, $skin, $source, $notify) {
            $this->lock($user);
            $owned = $this->owns($user, $skin);
            $origin = $source instanceof User ? SkinOrigin::ADMIN : SkinOrigin::ACHIEVEMENT;
            if (!$this->addOrigin($user, $skin, $origin, $source->id)) {
                return false;
            }
            if ($notify && !$owned && $this->settings()->enabled) {
                $this->notifications->skinReceived($user, $skin);
            }

            return true;
        });
    }

    /**
     * The players who reached this level (in one period at least, for an achievement by period) and whom it did not give
     * this skin: a level whose skin was chosen after they reached it. Not the ones from whom an admin removed it, wherever
     * it came from, unless they bought it or were given it again. The level may be unsaved.
     *
     * @return Builder<User>
     */
    public function receivers(AchievementLevel $level, string $skin): Builder
    {
        return User::query()
            ->whereIn('id', UserAchievementProgress::query()->select('user_id')
                ->where('achievement_id', $level->achievement_id)
                ->where('completed_level', '>=', $level->level))
            ->whereNotIn('id', UserSkin::query()->select('user_id')
                ->where('skin', $skin)
                ->where(fn (Builder $query) => $query->whereNotNull('revoked_at')
                    ->orWhere(fn (Builder $query) => $query->where('origin', SkinOrigin::ACHIEVEMENT->value)->where('source_id', $level->id ?? 0))));
    }

    // the skin given to the next $limit receivers of the level, by id from $afterUserId: the id of the last one, null when
    // none is left. Each one on its own: done again after a failure, nobody gets it twice
    public function giveToReceivers(AchievementLevel $level, string $skin, int $afterUserId, int $limit): ?int
    {
        $ids = $this->receivers($level, $skin)->where('id', '>', $afterUserId)->orderBy('id')->limit($limit)->pluck('id');
        foreach ($ids as $id) {
            DB::transaction(function () use ($level, $skin, $id) {
                $user = User::query()->whereKey($id)->lockForUpdate()->first();
                // (the level may be lost meanwhile: what takes it back locks the player too, before or after this)
                if ($user && $this->receivers($level, $skin)->whereKey($id)->exists()) {
                    $this->grant($user, $skin, $level);
                }
            });
        }

        return $ids->count() === $limit ? $ids->last() : null;
    }

    // what a level gave the player, once he lost it (the skins of now or of before, if the level changed of skin). Not the
    // rows of the skins an admin removed: the level reached again must not give them again
    public function takeBack(User $user, AchievementLevel $level): void
    {
        $this->removeOrigins($user, UserSkin::query()
            ->where('user_id', $user->id)
            ->where('origin', SkinOrigin::ACHIEVEMENT->value)
            ->where('source_id', $level->id)
            ->whereNull('revoked_at'));
    }

    // a skin removed by an admin, wherever it came from: nothing is paid back. Its rows stay, revoked: no level already
    // reached gives it again (it can still be bought, given by an admin or by a level reached later)
    public function revoke(User $user, string $skin): void
    {
        DB::transaction(function () use ($user, $skin) {
            $worn = $this->lock($user);
            $this->origins($user, $skin)->update(['revoked_at' => now()]);
            if ($worn === $skin) {
                $this->wear($user, null);
            }
        });
    }

    /**
     * The levels that gave the player a skin an admin removed since: they don't give it again.
     *
     * @return Collection<int, UserSkin> their skin and their source_id
     */
    public function revokedLevels(User $user): Collection
    {
        return UserSkin::query()
            ->where('user_id', $user->id)
            ->where('origin', SkinOrigin::ACHIEVEMENT->value)
            ->whereNotNull('revoked_at')
            ->get(['skin', 'source_id']);
    }

    /**
     * Levels deleted and created again: what they gave or must not give again follows them.
     *
     * @param  array<int, int>  $newIds  by old id
     */
    public function moveLevels(array $newIds): void
    {
        $sources = fn () => UserSkin::query()->where('origin', SkinOrigin::ACHIEVEMENT->value);
        foreach ($sources()->distinct()->pluck('source_id') as $oldId) {
            if (isset($newIds[$oldId])) {
                $sources()->where('source_id', $oldId)->update(['source_id' => $newIds[$oldId]]);
            }
        }
    }

    // the skin worn goes away with its last origin
    private function removeOrigins(User $user, Builder $origins): void
    {
        DB::transaction(function () use ($user, $origins) {
            $worn = $this->lock($user);
            $origins->delete();
            if ($worn !== null && !$this->origins($user, $worn)->exists()) {
                $this->wear($user, null);
            }
        });
    }

    // false when this source gave it already: a level only once, even if an admin removed the skin since
    private function addOrigin(User $user, string $skin, SkinOrigin $origin, int $sourceId = 0): bool
    {
        $row = UserSkin::query()->firstOrCreate([
            'user_id' => $user->id,
            'skin' => $skin,
            'origin' => $origin,
            'source_id' => $sourceId,
        ]);
        if ($row->revoked_at !== null && $origin !== SkinOrigin::ACHIEVEMENT) {
            return $row->forceFill(['revoked_at' => null, 'created_at' => now()])->save();
        }

        return $row->wasRecentlyCreated;
    }

    private function wear(User $user, ?string $skin): void
    {
        User::query()->whereKey($user->id)->update(['skin' => $skin]);
        $user->setAttribute('skin', $skin);
        $user->syncOriginalAttribute('skin');
    }

    // the player locked until the end of the transaction: the skin he wears then
    private function lock(User $user): ?string
    {
        return User::query()->whereKey($user->id)->lockForUpdate()->value('skin');
    }

    /** @return Builder<UserSkin> the ones not revoked */
    private function origins(User $user, string $skin): Builder
    {
        return UserSkin::query()->where('user_id', $user->id)->where('skin', $skin)->whereNull('revoked_at');
    }

    private function exists(string $skin): bool
    {
        return array_key_exists($skin, config('kado.skins'));
    }

    private function assertEnabled(): void
    {
        if (!$this->settings()->enabled) {
            throw new SkinException(__('server.skins.disabled'));
        }
    }

    private function settings(): SkinSettings
    {
        return app(SkinSettings::class);
    }
}
