<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('event_settings', function (Blueprint $table) {
            $table->foreignId('public_institution_id')->nullable()->constrained('institutions')->restrictOnDelete();
        });
        DB::transaction(function () {
            $settings = DB::table('event_settings')->where('id', 1)->lockForUpdate()->first();
            $matches = DB::table('institutions')->whereRaw('lower(trim(name)) = ?', ['umum/perorangan'])->get(['id']);
            $institution = $matches->count() === 1 ? $matches->first() : null;
            $faqs = json_decode($settings->faqs, true, 512, JSON_THROW_ON_ERROR);
            $oldAnswer = 'BEDAS RUN 5K adalah fun run, INCLUSIVE RUN 2K adalah lari dan jalan inklusif, dan INTEGRITY PARADE adalah jalan bersama membawa pesan antikorupsi. Peserta Umum dan Undangan dapat memilih ketiganya sesuai jadwal dan kuota panitia. Peserta Undangan menggunakan tautan khusus dari panitia.';
            foreach ($faqs as &$faq) {
                if ($faq['question'] === 'Apa perbedaan ketiga aktivitas?' && $faq['answer'] === $oldAnswer) {
                    $faq['answer'] = 'BEDAS RUN 5K adalah fun run, INCLUSIVE RUN 2K adalah lari dan jalan inklusif, dan INTEGRITY PARADE adalah jalan bersama membawa pesan antikorupsi. Peserta Umum hanya dapat mendaftar BEDAS RUN 5K dengan instansi otomatis Umum/Perorangan. Peserta Undangan dapat memilih ketiga aktivitas sesuai jadwal dan kuota melalui tautan khusus panitia.';
                }
            }
            unset($faq);
            DB::table('event_settings')->where('id', 1)->update(['public_institution_id' => $institution?->id, 'faqs' => json_encode($faqs, JSON_THROW_ON_ERROR)]);
            DB::table('participant_types')->where('code', 'public')->update(['activity_ids' => '[1]']);
        });
    }

    public function down(): void
    {
        Schema::table('event_settings', fn (Blueprint $table) => $table->dropConstrainedForeignId('public_institution_id'));
        DB::table('participant_types')->where('code', 'public')->update(['activity_ids' => '[1,2,3]']);
        // Konten FAQ dan riwayat peserta dipertahankan saat rollback.
    }
};
