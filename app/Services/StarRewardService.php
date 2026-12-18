<?php

namespace App\Services;

use App\Enums\KadoPointReason;
use App\Models\Period;
use App\Models\StarRewardResult;
use App\Models\UserStar;
use App\Settings\SiteSettings;
use Illuminate\Support\Facades\DB;

/**
 * The stars of a period, paid at its close: each star won on a game brings the Kado points of its colour
 * (SiteSettings::$star_reward_*), and those of the colours below it (a red star from nothing: green + orange + red).
 * Read from the counters of user_stars, cumulated by construction (a red star also counts a green and an orange one).
 * The results are not changed afterwards (a run found to be a cheat later takes nothing back, as for the other rewards
 * of the close).
 */
class StarRewardService
{
    public function closePeriod(Period $period): void
    {
        if ($period->starRewardResults()->exists()) {
            return;
        }

        $settings = app(SiteSettings::class);
        $values = [
            'green_stars' => max(0, $settings->star_reward_green),
            'orange_stars' => max(0, $settings->star_reward_orange),
            'red_stars' => max(0, $settings->star_reward_red),
            'purple_stars' => max(0, $settings->star_reward_purple),
        ];

        // (green_stars counts every game with a star: the players without one are skipped)
        $stars = UserStar::query()
            ->where('period_id', $period->id)
            ->where('green_stars', '>', 0)
            ->orderBy('user_id')
            ->get();

        DB::transaction(function () use ($period, $stars, $values) {
            foreach ($stars as $star) {
                $counters = [];
                $reward = 0;
                foreach ($values as $column => $value) {
                    $counters[$column] = (int) $star->{$column};
                    $reward += $counters[$column] * $value;
                }
                $result = StarRewardResult::query()->create([
                    'period_id' => $period->id,
                    'user_id' => $star->user_id,
                    ...$counters,
                    'kado_points' => $reward,
                ]);

                if ($result->kado_points <= 0) {
                    continue;
                }

                $userPoint = app(KadoLedger::class)->credit($result->user_id, $result->kado_points, KadoPointReason::STAR_REWARD, $period, $period->id);

                $result->user_point_id = $userPoint->id;
                $result->save();
            }
        });
    }
}
