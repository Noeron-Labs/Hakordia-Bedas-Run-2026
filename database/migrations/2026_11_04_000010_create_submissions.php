<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('submissions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('reservation_id')->unique()->constrained();
            $table->foreignId('identity_id')->unique()->constrained();
            $table->string('name', 150);
            $table->string('status')->default('pending')->index();
            $table->text('private_data');
            $table->timestampTz('consented_at');
            $table->string('consent_version');
            $table->foreignId('reviewed_by')->nullable()->constrained('users');
            $table->timestampTz('reviewed_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->timestampsTz();
        });
        DB::statement("ALTER TABLE submissions ADD CONSTRAINT submission_status CHECK (status IN ('pending', 'valid', 'rejected'))");
        DB::statement("ALTER TABLE submissions ADD CONSTRAINT submission_decision CHECK ((status = 'pending' AND reviewed_by IS NULL AND reviewed_at IS NULL AND rejection_reason IS NULL) OR (status = 'valid' AND reviewed_by IS NOT NULL AND reviewed_at IS NOT NULL AND rejection_reason IS NULL) OR (status = 'rejected' AND reviewed_by IS NOT NULL AND reviewed_at IS NOT NULL AND rejection_reason IS NOT NULL AND length(trim(rejection_reason)) > 0))");
    }

    public function down(): void
    {
        if (! app()->environment('testing') && DB::table('submissions')->exists()) {
            throw new RuntimeException('Pengajuan sudah digunakan. Pertahankan skema atau pulihkan backup terencana.');
        }
        Schema::dropIfExists('submissions');
    }
};
