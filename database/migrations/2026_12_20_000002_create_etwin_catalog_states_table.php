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
        // one row (App\Models\EtwinCatalogState): in the database because storage/ and the cache are wiped at each deploy
        Schema::create('etwin_catalog_states', function (Blueprint $table) {
            $table->id();
            // the last attempt: App\Enums\CatalogResult
            $table->timestamp('attempted_at')->nullable();
            $table->string('result', 32)->nullable();
            $table->unsignedInteger('stats_count')->default(0);
            $table->unsignedInteger('goals_count')->default(0);
            $table->text('error')->nullable();
            $table->json('details')->nullable();
            // the last catalogue accepted by Eternaltwin
            $table->timestamp('accepted_at')->nullable();
            $table->string('accepted_channel')->nullable();
            $table->string('accepted_hash', 64)->nullable();
            $table->json('accepted_keys')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('etwin_catalog_states');
    }
};
