<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $defaults = [
            ['question' => 'Apakah tiket acara ini gratis?', 'answer' => 'Ya. Seluruh tiket HAKORDIA BEDAS RUN 2026 gratis. Pendaftaran mengikuti jadwal dan kuota yang ditetapkan panitia.'],
            ['question' => 'Apa perbedaan ketiga aktivitas?', 'answer' => 'BEDAS RUN 5K adalah fun run, INCLUSIVE RUN 2K adalah lari dan jalan inklusif, dan INTEGRITY PARADE adalah jalan bersama membawa pesan antikorupsi. Peserta Umum dan Undangan dapat memilih ketiganya sesuai jadwal dan kuota panitia. Peserta Undangan menggunakan tautan khusus dari panitia.'],
            ['question' => 'Apakah pendamping perlu mendaftar?', 'answer' => 'Ya. Pendamping mendaftar sebagai peserta sendiri, menggunakan NIK dan jatah tiket sendiri.'],
            ['question' => 'Berapa lama slot saya disimpan?', 'answer' => 'Durasi awal reservasi adalah 10 menit. Batas waktu yang berlaku ditampilkan saat reservasi dibuat. Selesaikan data dan konfirmasi sebelum batas waktu berakhir.'],
            ['question' => 'Bagaimana cara menyimpan tiket?', 'answer' => 'Setelah berhasil mendaftar, simpan tautan rahasia tiket dan unduh gambarnya. QR yang sama digunakan untuk pengambilan race pack dan photo booth. Pemulihan otomatis dan pengiriman WhatsApp/email belum tersedia.'],
        ];
        DB::transaction(function () use ($defaults) {
            $settings = DB::table('event_settings')->where('id', 1)->lockForUpdate()->first();
            $existing = json_decode($settings->faqs, true, 512, JSON_THROW_ON_ERROR);
            DB::table('event_settings')->where('id', 1)->update([
                'faqs' => json_encode([...$defaults, ...$existing], JSON_THROW_ON_ERROR),
            ]);
        });
    }

    public function down(): void
    {
        // Konten yang mungkin sudah diedit panitia dipertahankan saat rollback.
    }
};
