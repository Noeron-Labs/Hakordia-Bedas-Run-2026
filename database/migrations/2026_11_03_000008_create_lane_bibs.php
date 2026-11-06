<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bib_series', function (Blueprint $t) {
            $t->string('lane')->primary();
            $t->string('prefix', 8)->unique();
        });
        DB::table('bib_series')->insert([['lane' => 'public', 'prefix' => '52'], ['lane' => 'internal', 'prefix' => '53']]);
        Schema::table('invitations', function (Blueprint $t) {
            $t->string('institution_name', 150)->nullable();
            $t->foreignId('allocation_id')->nullable()->constrained();
            $t->foreignId('draft_identity_id')->nullable()->constrained('identities');
            $t->text('draft_data')->nullable();
        });
        DB::statement('CREATE UNIQUE INDEX one_invitation_draft_identity ON invitations(draft_identity_id) WHERE draft_identity_id IS NOT NULL');
        foreach (['reservations', 'tickets'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->foreignId('institution_id')->nullable()->change();
                $t->string('institution_name', 150)->nullable();
                $t->string('bib_lane')->nullable();
            });
        }
        Schema::create('bib_numbers', function (Blueprint $t) {
            $t->string('bib', 16)->primary();
            $t->string('lane');
            $t->foreign('lane')->references('lane')->on('bib_series');
            $t->unsignedInteger('number');
            $t->foreignId('invitation_id')->nullable()->unique()->constrained();
            $t->foreignUuid('reservation_id')->nullable()->unique()->constrained();
            $t->unique(['lane', 'number']);
        });
        DB::statement('ALTER TABLE bib_numbers ADD CONSTRAINT lane_number_range CHECK (number BETWEEN 1 AND 9999)');
    }

    public function down(): void
    {
        if (! app()->environment('testing') && (DB::table('bib_numbers')->exists() || DB::table('invitations')->whereNotNull('institution_name')->exists() || DB::table('reservations')->whereNotNull('bib_lane')->exists())) {
            throw new RuntimeException('Pertahankan skema BIB: sudah ada pesanan, draf, atau reservasi baru. Gunakan backup untuk rollback terencana.');
        }
        Schema::dropIfExists('bib_numbers');
        foreach (['reservations', 'tickets'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->dropColumn(['institution_name', 'bib_lane']);
                if (! app()->environment('testing')) {
                    $t->foreignId('institution_id')->nullable(false)->change();
                }
            });
        }
        Schema::table('invitations', function (Blueprint $t) {
            $t->dropConstrainedForeignId('allocation_id');
            $t->dropConstrainedForeignId('draft_identity_id');
            $t->dropColumn(['institution_name', 'draft_data']);
        });
        Schema::dropIfExists('bib_series');
    }
};
