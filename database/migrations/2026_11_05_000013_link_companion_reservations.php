<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->foreignUuid('parent_reservation_id')->nullable()->unique()->constrained('reservations')->restrictOnDelete();
        });
        DB::statement('ALTER TABLE reservations ADD CONSTRAINT companion_not_self CHECK (parent_reservation_id IS NULL OR parent_reservation_id <> id)');
    }

    public function down(): void
    {
        if (! app()->environment('testing') && DB::table('reservations')->whereNotNull('parent_reservation_id')->exists()) {
            throw new RuntimeException('Paket pendamping sudah digunakan. Pertahankan skema dan gunakan rilis kompatibel.');
        }
        DB::statement('ALTER TABLE reservations DROP CONSTRAINT companion_not_self');
        Schema::table('reservations', fn (Blueprint $table) => $table->dropConstrainedForeignId('parent_reservation_id'));
    }
};
