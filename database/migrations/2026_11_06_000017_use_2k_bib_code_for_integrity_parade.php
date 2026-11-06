<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('tickets')->whereIn('allocation_id', DB::table('allocations')->where('activity_id', 3)->select('id'))
            ->whereIn('bib_code', ['M1', 'F1'])->update(['bib_code' => DB::raw("CASE bib_code WHEN 'M1' THEN 'M2' ELSE 'F2' END")]);
    }

    public function down(): void
    {
        // Kode jarak yang disepakati tidak dikembalikan ke kode sementara; pemulihan memakai backup terencana.
    }
};
