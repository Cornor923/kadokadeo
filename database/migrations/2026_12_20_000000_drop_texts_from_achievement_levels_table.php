<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// the texts of the levels are in resources/lang/<language>/achievements
return new class() extends Migration
{
    public function up(): void
    {
        Schema::table('achievement_levels', function (Blueprint $table) {
            $table->dropColumn(['title', 'description']);
        });
    }

    // (empty: the texts are no longer in the seeder)
    public function down(): void
    {
        Schema::table('achievement_levels', function (Blueprint $table) {
            $table->string('title')->nullable();
            $table->text('description')->nullable();
        });
    }
};
