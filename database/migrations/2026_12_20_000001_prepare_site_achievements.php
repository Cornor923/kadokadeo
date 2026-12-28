<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// The achievements of the site (seeded by AchievementsSeeder, filled by kado:achievements:fill-site) replace the « stars » and
// « paradise_league » of each game: these ones have no rule nor texts anymore, they are hidden until
// kado:achievements:remove-common deletes them.
// The index on the promotions is built CONCURRENTLY on PostgreSQL, as the other ones (it can't run in a transaction)
return new class() extends Migration
{
    public $withinTransaction = false;

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::table('achievements')
            ->whereNotNull('game_id')
            ->whereIn('key', ['stars', 'paradise_league'])
            ->update(['is_active' => false]);

        // (the unique index on game_id and key does not see two achievements without a game)
        DB::statement('CREATE UNIQUE INDEX IF NOT EXISTS achievements_site_key_unique ON achievements (key) WHERE game_id IS NULL');
        // the promotions of a player, read when one of his achievements may progress
        $concurrently = DB::getDriverName() === 'pgsql' ? 'CONCURRENTLY' : '';
        DB::statement("CREATE INDEX {$concurrently} IF NOT EXISTS league_promotions_user_id_index ON league_promotions (user_id)");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS league_promotions_user_id_index');
        DB::statement('DROP INDEX IF EXISTS achievements_site_key_unique');
    }
};
