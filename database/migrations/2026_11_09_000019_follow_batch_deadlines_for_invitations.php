<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            DB::table('event_settings')->where('id', 1)->lockForUpdate()->first();
            DB::statement('UPDATE invitations AS i SET expires_at = b.closes_at, updated_at = CURRENT_TIMESTAMP FROM batches AS b WHERE i.batch_id = b.id AND i.expires_at IS DISTINCT FROM b.closes_at');
        });
    }

    public function down(): void
    {
        // Penyesuaian kebijakan tanggal tidak mengembalikan batas kustom lama; pemulihan memakai backup.
    }
};
