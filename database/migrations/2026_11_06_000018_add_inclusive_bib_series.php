<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['public' => ['52', '5'], 'internal' => ['53', '9']] as $lane => [$old, $prefix]) {
            $used = DB::table('bib_numbers')->where('lane', $lane)->exists()
                || DB::table('reservations')->where('bib_lane', $lane)->exists()
                || DB::table('tickets')->where('bib_lane', $lane)->exists();
            if (! $used && ! DB::table('bib_series')->where('prefix', $prefix)->exists()) {
                DB::table('bib_series')->where('lane', $lane)->where('prefix', $old)->update(['prefix' => $prefix]);
            }
        }
        if (! DB::table('bib_series')->where('lane', 'inclusive')->exists()) {
            if (DB::table('bib_series')->where('prefix', '7')->exists()) {
                throw new RuntimeException('Prefix 7 sudah digunakan seri lain. Tinjau pengaturan BIB sebelum menambahkan seri disabilitas dan pendamping.');
            }
            DB::table('bib_series')->insert(['lane' => 'inclusive', 'prefix' => '7']);
        }
    }

    public function down(): void
    {
        if (DB::table('bib_numbers')->where('lane', 'inclusive')->exists()
            || DB::table('reservations')->where('bib_lane', 'inclusive')->exists()
            || DB::table('tickets')->where('bib_lane', 'inclusive')->exists()) {
            if (! app()->environment('testing')) {
                throw new RuntimeException('Seri disabilitas dan pendamping sudah digunakan. Pertahankan skema dan nomor BIB.');
            }

            return;
        }
        DB::table('bib_series')->where('lane', 'inclusive')->delete();
        // Prefix Umum/Undangan yang sudah dikonfigurasi tidak dikembalikan saat rollback.
    }
};
