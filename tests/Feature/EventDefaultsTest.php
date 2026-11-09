<?php

namespace Tests\Feature;

use App\Models\EventSetting;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Tests\TestCase;

class EventDefaultsTest extends TestCase
{
    use DatabaseMigrations;

    public function test_fresh_database_uses_the_public_settings_and_faq_snapshot(): void
    {
        $defaults = require config_path('event_defaults.php');
        $this->assertSame($defaults, EventSetting::findOrFail(1)->only(array_keys($defaults)));
        $this->assertSame(3, $defaults['reservation_minutes']);
        $this->assertCount(10, $defaults['faqs']);
        $this->assertSame(['XS', 'S', 'M', 'L', 'XL', '2XL', '3XL', '4XL', '5XL'], $defaults['jersey_sizes']);
        $this->assertSame(['reservation_minutes', 'announcement', 'contact', 'race_pack_info', 'race_pack_invitation_info', 'jersey_sizes', 'faqs'], array_keys($defaults));
    }

    public function test_defaults_migration_is_idempotent_and_never_overwrites_admin_edits_or_empty_faqs(): void
    {
        $migration = require database_path('migrations/2026_11_09_000021_set_current_event_defaults.php');
        $settings = EventSetting::findOrFail(1);
        $before = $settings->getRawOriginal();
        $migration->up();
        $this->assertSame($before, $settings->fresh()->getRawOriginal());
        foreach ([[['question' => 'FAQ panitia sintetis?', 'answer' => 'Jawaban khusus.']], []] as $faqs) {
            $settings->update(['reservation_minutes' => 11, 'contact' => 'Kontak panitia sintetis', 'race_pack_info' => 'Jadwal lain', 'faqs' => $faqs]);
            $before = $settings->fresh()->getRawOriginal();
            $migration->up();
            $migration->down();
            $this->assertSame($before, $settings->fresh()->getRawOriginal());
        }
    }
}
