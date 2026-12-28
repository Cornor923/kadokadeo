<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // the skins of the names of the players (kado.skins, App\Services\SkinService), one row by origin: a skin is owned
        // while one is left
        Schema::create('user_skins', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('skin', 32);
            // App\Enums\SkinOrigin
            $table->string('origin', 16);
            // the achievement level or the admin, 0 for a purchase: never null (two nulls are not the same for a unique
            // key), no foreign key (the skin stays without its level or its admin)
            $table->unsignedBigInteger('source_id')->default(0);
            // an admin removed the skin: the row stays, so that no level already reached gives it again
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'skin', 'origin', 'source_id']);
        });

        // the skin he wears (null: none)
        Schema::table('users', function (Blueprint $table) {
            $table->string('skin', 32)->nullable();
        });

        // the skin a notification is about (NotificationType::SKIN_RECEIVED)
        Schema::table('user_notifications', function (Blueprint $table) {
            $table->string('skin', 32)->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // (a type the code of before does not know: the notifications of the player would fail)
        DB::table('user_notifications')->where('type', 'skin_received')->delete();
        Schema::table('user_notifications', function (Blueprint $table) {
            $table->dropColumn('skin');
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('skin');
        });
        Schema::dropIfExists('user_skins');
    }
};
