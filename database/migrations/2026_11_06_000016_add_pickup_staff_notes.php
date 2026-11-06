<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pickups', fn (Blueprint $table) => $table->text('staff_note')->nullable());
    }

    public function down(): void
    {
        if (! app()->environment('testing') && DB::table('pickups')->whereNotNull('staff_note')->exists()) {
            throw new RuntimeException('Catatan petugas sudah digunakan. Pertahankan skema atau pulihkan backup terencana.');
        }
        Schema::table('pickups', fn (Blueprint $table) => $table->dropColumn('staff_note'));
    }
};
