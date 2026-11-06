<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invitations', function (Blueprint $table) {
            $table->string('name', 150)->default('Undangan');
            $table->foreignId('batch_id')->nullable()->constrained()->restrictOnDelete();
            $table->boolean('active')->default(false);
        });
        DB::statement('ALTER TABLE invitations ADD CONSTRAINT invitation_limit_valid CHECK (max_uses >= 0 AND (NOT active OR (batch_id IS NOT NULL AND max_uses > 0)))');
        Schema::table('reservations', function (Blueprint $table) {
            $table->foreignId('invitation_id')->nullable()->constrained()->restrictOnDelete();
            $table->index(['invitation_id', 'status', 'expires_at']);
        });
    }

    public function down(): void
    {
        // shortcut: down menghapus provenance undangan, pertahankan skema atau pulihkan backup bila fitur sudah dipakai.
        Schema::table('reservations', function (Blueprint $table) {
            $table->dropIndex(['invitation_id', 'status', 'expires_at']);
            $table->dropConstrainedForeignId('invitation_id');
        });
        DB::statement('ALTER TABLE invitations DROP CONSTRAINT invitation_limit_valid');
        Schema::table('invitations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('batch_id');
            $table->dropColumn(['name', 'active']);
        });
    }
};
