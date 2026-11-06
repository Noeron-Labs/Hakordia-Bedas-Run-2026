<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pickups', function (Blueprint $table) {
            $table->string('collection_method', 20)->nullable();
            $table->text('representative_data')->nullable();
        });
        Schema::table('audits', fn (Blueprint $table) => $table->text('private_data')->nullable());
        DB::statement("ALTER TABLE pickups ADD CONSTRAINT pickup_receiver CHECK ((collection_method IS NULL AND representative_data IS NULL) OR (collection_method IS NOT NULL AND collection_method = 'self' AND representative_data IS NULL) OR (collection_method IS NOT NULL AND collection_method = 'representative' AND representative_data IS NOT NULL))");
    }

    public function down(): void
    {
        if (! app()->environment('testing') && (DB::table('pickups')->whereNotNull('collection_method')->exists() || DB::table('audits')->whereNotNull('private_data')->exists())) {
            throw new RuntimeException('Data penerima race pack sudah digunakan. Pertahankan skema atau pulihkan backup terencana.');
        }
        DB::statement('ALTER TABLE pickups DROP CONSTRAINT pickup_receiver');
        Schema::table('pickups', fn (Blueprint $table) => $table->dropColumn(['collection_method', 'representative_data']));
        Schema::table('audits', fn (Blueprint $table) => $table->dropColumn('private_data'));
    }
};
