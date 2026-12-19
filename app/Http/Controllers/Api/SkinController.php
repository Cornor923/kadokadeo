<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureSkinsAreEnabled;
use App\Models\AchievementLevel;
use App\Models\User;
use App\Models\UserSkin;
use App\Services\SkinService;
use App\Settings\SiteSettings;
use App\Settings\SkinSettings;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Collection;

// the skins of the name of the player (kado.skins, App\Services\SkinService), on his account page
class SkinController extends Controller implements HasMiddleware
{
    public static function middleware()
    {
        return [
            new Middleware('auth:sanctum'),
            new Middleware(EnsureSkinsAreEnabled::class),
            new Middleware('throttle:10,1,skins', only: ['buy']),
        ];
    }

    // the skins he owns and the ones he can get: the others are only given by the admins, and kept secret
    public function index(Request $request, SkinService $skins, SkinSettings $settings)
    {
        $user = $request->user();
        $owned = $skins->ownedBy($user);
        $worn = $skins->shown($user->skin);
        $levels = $this->levelsToReach($user, array_diff(array_keys(config('kado.skins')), $owned));

        return [
            'data' => collect(config('kado.skins'))
                ->filter(fn (array $skin, string $key) => in_array($key, $owned, true) || $settings->isForSale($key) || $levels->has($key))
                ->map(fn (array $skin, string $key) => [
                    'key' => $key,
                    // null: not for sale
                    'price' => $settings->isForSale($key) ? $settings->price($key) : null,
                    'owned' => in_array($key, $owned, true),
                    'active' => $worn === $key,
                    // the levels of achievements that would give it to him (none once he owns it)
                    'levels' => $levels->get($key, collect())->map(fn (AchievementLevel $level) => [
                        'game' => $level->achievement->game?->name,
                        'level' => $level->level,
                        'title' => $level->title,
                        'description' => $level->description,
                    ])->values(),
                ])->values(),
        ];
    }

    // price: the one he accepted (an unknown skin and a secret one get the same answer)
    public function buy(Request $request, string $skin, SkinService $skins)
    {
        $price = $request->validate(['price' => ['required', 'integer']])['price'];
        $skins->buy($request->user(), $skin, (int) $price);

        return response()->noContent();
    }

    // null: none
    public function select(Request $request, SkinService $skins)
    {
        $skin = $request->validate(['skin' => ['present', 'nullable', 'string']])['skin'];
        if ($skin === null) {
            $skins->unequip($request->user());
        } else {
            $skins->equip($request->user(), $skin);
        }

        return response()->noContent();
    }

    /**
     * The levels that give these skins, by skin: the ones that can be reached (as the achievements of the site, see
     * AchievementController), without the ones whose skin an admin removed from the player (they don't give it again) nor
     * the ones he has reached already (their skin was removed, or is on its way: App\Jobs\GiveLevelSkin).
     *
     * @param  array<string>  $skins
     * @return Collection<string, EloquentCollection<int, AchievementLevel>>
     */
    private function levelsToReach(User $user, array $skins): Collection
    {
        if (!app(SiteSettings::class)->achievements_enabled) {
            return collect();
        }
        $revoked = app(SkinService::class)->revokedLevels($user);

        return AchievementLevel::query()
            ->whereIn('skin', $skins)
            ->whereHas('achievement', fn ($achievement) => $achievement->shown())
            ->whereNotExists(fn ($progress) => $progress->from('user_achievement_progress')
                ->where('user_id', $user->id)
                ->whereColumn('achievement_id', 'achievement_levels.achievement_id')
                ->whereColumn('completed_level', '>=', 'achievement_levels.level'))
            ->with('achievement.game')
            ->orderBy('achievement_id')
            ->orderBy('level')
            ->get()
            ->reject(fn (AchievementLevel $level) => $revoked->contains(fn (UserSkin $row) => $row->skin === $level->skin && $row->source_id === $level->id))
            ->groupBy('skin')
            ->toBase();
    }
}
