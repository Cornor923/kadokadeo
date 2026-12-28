<?php

use App\Services\PeriodClosure;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        Schema::table('periods', function (Blueprint $table) {
            // the steps of its close done, by step (App\Services\PeriodClosure::STEPS): {"leagues": "2026-...", ...}
            $table->json('closed_steps')->nullable();
        });

        // the periods closed before: done, whatever happened then (they were never closed again)
        $latest = DB::table('periods')->max('id');
        if ($latest !== null) {
            $now = now()->toIso8601String();
            DB::table('periods')->where('id', '<', $latest)->update([
                'closed_steps' => json_encode(array_fill_keys(PeriodClosure::STEPS, $now)),
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('periods', function (Blueprint $table) {
            $table->dropColumn('closed_steps');
        });
    }
};
