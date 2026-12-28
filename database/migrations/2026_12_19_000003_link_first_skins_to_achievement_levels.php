<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class() extends Migration
{
    // the first skins given by the achievements: game_key, achievement, level, skin. Here for a database that has its
    // achievements, in AchievementsSeeder for a new one; the admins change them afterwards
    private const SKINS = [
        ['interwheel', 'elevation', 3, 'encre'],
        ['ironchouquette', 'lapinvincibles_wave', 1, 'chouquette'],
        ['opalus2', 'rainbow', 1, 'arc-en-ciel'],
        ['tubulo', 'green_paint', 3, 'tubulo'],
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // (game_key: App\Models\Game::getGameKeyAttribute)
        $games = DB::table('games')->pluck('id', 'name')
            ->mapWithKeys(fn (int $id, string $name) => [Str::of($name)->ascii()->lower()->replaceMatches('/[^a-z0-9]/', '')->toString() => $id]);

        foreach (self::SKINS as [$game, $key, $number, $skin]) {
            if (!$games->has($game)) {
                continue;
            }
            $level = DB::table('achievement_levels')
                ->join('achievements', 'achievements.id', '=', 'achievement_levels.achievement_id')
                ->where('achievements.game_id', $games[$game])
                ->where('achievements.key', $key)
                ->where('achievement_levels.level', $number)
                ->whereNull('achievement_levels.skin')
                ->first(['achievement_levels.id', 'achievement_levels.achievement_id']);
            if (!$level) {
                continue;
            }

            DB::table('achievement_levels')->where('id', $level->id)->update(['skin' => $skin]);
            // the players who have the level receive it now, without a notification
            DB::table('user_achievement_progress')
                ->where('achievement_id', $level->achievement_id)
                ->where('completed_level', '>=', $number)
                ->distinct()
                ->pluck('user_id')
                ->chunk(1000)
                ->each(fn ($userIds) => DB::table('user_skins')->insertOrIgnore($userIds->map(fn (int $userId) => [
                    'user_id' => $userId,
                    'skin' => $skin,
                    'origin' => 'achievement',
                    'source_id' => $level->id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ])->all()));
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // the links go with their column, the skins given with their table (the two migrations before)
    }
};
