<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // what Eternaltwin may hold about each player (App\Models\EtwinPlayerProgress)
        Schema::create('etwin_player_progress', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained()->onDelete('cascade');
            // App\Enums\EtwinProgressStatus
            $table->string('status', 16);
            // the values sent last, by achievement (AchievementCatalog::statKey)
            $table->json('stats');
            // the next sending unlocks the levels without telling anybody
            $table->boolean('is_silent');
        });

        // one row (App\Models\EtwinProgressState)
        Schema::create('etwin_progress_states', function (Blueprint $table) {
            $table->id();
            // whom the rows above are about (EtwinActivityApi::channel)
            $table->string('channel')->nullable();
            // the achievements whose past is imported: the next levels are told
            $table->json('imported_keys')->nullable();
            // the progress changed before is sent
            $table->timestamp('read_until')->nullable();
            // the catalogue of the last pass (EtwinCatalogState::$accepted_at)
            $table->timestamp('catalog_accepted_at')->nullable();
            // the last pass: App\Enums\ProgressResult
            $table->timestamp('attempted_at')->nullable();
            $table->string('result', 32)->nullable();
            // the last pass that had something to send
            $table->timestamp('sent_at')->nullable();
            $table->unsignedInteger('sent_count')->default(0);
            $table->unsignedInteger('unknown_count')->default(0);
            $table->unsignedInteger('erased_count')->default(0);
            // the last pass that sent every player again
            $table->timestamp('all_sent_at')->nullable();
            // the last failure, until what it left is sent
            $table->timestamp('failed_at')->nullable();
            $table->text('error')->nullable();
            $table->json('details')->nullable();
        });

        // the players whose progress changed are read every minute
        Schema::table('user_achievement_progress', function (Blueprint $table) {
            $table->index('updated_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('user_achievement_progress', function (Blueprint $table) {
            $table->dropIndex(['updated_at']);
        });
        Schema::dropIfExists('etwin_progress_states');
        Schema::dropIfExists('etwin_player_progress');
    }
};
