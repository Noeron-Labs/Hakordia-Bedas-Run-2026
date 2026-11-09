<?php

use App\Models\EventSetting;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            $settings = DB::table('event_settings')->where('id', 1)->lockForUpdate()->first();
            $faqs = json_decode($settings->faqs, true, 512, JSON_THROW_ON_ERROR);
            // Hanya ganti default historis yang utuh; perubahan panitia sekecil apa pun dipertahankan.
            $untouched = (int) $settings->reservation_minutes === 10
                && $settings->announcement === null && $settings->contact === null
                && $settings->race_pack_info === null && $settings->race_pack_invitation_info === null
                && json_decode($settings->jersey_sizes, true, 512, JSON_THROW_ON_ERROR) === []
                && hash('sha256', json_encode($faqs, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)) === '8e10f58db635cd1c9682a938293ea205fc4f987b5db18e5351e8b71f4d60ac55';
            if ($untouched) {
                EventSetting::findOrFail(1)->update(require config_path('event_defaults.php'));
            }
        });
    }

    public function down(): void
    {
        // Konten yang dapat diedit panitia tidak ditimpa saat rollback.
    }
};
