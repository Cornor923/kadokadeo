<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        // the stars of a player in a period when it closed, and the Kado points they brought (App\Services\StarRewardService)
        Schema::create('star_reward_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('period_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // the counters of user_stars, cumulated (a red star also counts a green and an orange one)
            $table->unsignedInteger('green_stars');
            $table->unsignedInteger('orange_stars');
            $table->unsignedInteger('red_stars');
            $table->unsignedInteger('purple_stars');
            $table->unsignedBigInteger('kado_points');
            $table->foreignId('user_point_id')->nullable()->constrained('user_points')->nullOnDelete();
            $table->timestamps();

            $table->unique(['user_id', 'period_id']);
        });

        // the periods already closed (or whose close is running) pay no stars: nothing is given back for the past
        DB::table('periods')->whereNotNull('closed_steps')->orderBy('id')->each(function (object $period) {
            $steps = json_decode($period->closed_steps, true) ?: [];
            if (!isset($steps['stars'])) {
                DB::table('periods')->where('id', $period->id)->update(['closed_steps' => json_encode([...$steps, 'stars' => now()->toIso8601String()])]);
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('star_reward_results');
    }
};
