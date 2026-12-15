<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('allocations', function (Blueprint $table) {
            $table->integer('manual_slots')->default(0);
        });
        DB::statement('ALTER TABLE allocations ADD CONSTRAINT allocations_manual_slots_check CHECK (manual_slots >= 0 AND manual_slots <= quota)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE allocations DROP CONSTRAINT allocations_manual_slots_check');
        Schema::table('allocations', function (Blueprint $table) {
            $table->dropColumn('manual_slots');
        });
    }
};
