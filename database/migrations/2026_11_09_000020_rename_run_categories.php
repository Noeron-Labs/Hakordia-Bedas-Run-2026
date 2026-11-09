<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            $settings = DB::table('event_settings')->where('id', 1)->lockForUpdate()->first();
            foreach ([1 => 'Fun Run 5K', 2 => 'Inclusive Walk 2K'] as $id => $name) {
                DB::table('activities')->where('id', $id)->where('name', '!=', $name)->update(['name' => $name, 'updated_at' => now()]);
            }
            $old = ['HAKORDIA BEDAS RUN 5K', 'BEDAS RUN 5K', 'INCLUSIVE RUN 2K'];
            $new = ['Fun Run 5K', 'Fun Run 5K', 'Inclusive Walk 2K'];
            $faqs = json_decode($settings->faqs, true, 512, JSON_THROW_ON_ERROR);
            foreach ($faqs as &$faq) {
                foreach (['question', 'answer'] as $key) {
                    if (isset($faq[$key]) && is_string($faq[$key])) {
                        $faq[$key] = str_ireplace($old, $new, $faq[$key]);
                    }
                }
            }
            unset($faq);
            $updates = ['faqs' => json_encode($faqs, JSON_THROW_ON_ERROR)];
            foreach (['announcement', 'race_pack_info', 'race_pack_invitation_info'] as $key) {
                if (is_string($settings->{$key})) {
                    $updates[$key] = str_ireplace($old, $new, $settings->{$key});
                }
            }
            DB::table('event_settings')->where('id', 1)->update($updates);
        });
    }

    public function down(): void
    {
        // Nama kategori serta teks panitia tidak dikembalikan ke istilah lama; pemulihan memakai backup.
    }
};
