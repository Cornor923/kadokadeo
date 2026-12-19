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
        // the skin of the name a level gives with its Kado points (kado.skins, App\Services\SkinService), null for none
        Schema::table('achievement_levels', function (Blueprint $table) {
            $table->string('skin', 32)->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('achievement_levels', function (Blueprint $table) {
            $table->dropColumn('skin');
        });
    }
};
