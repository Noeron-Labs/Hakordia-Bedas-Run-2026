<?php

namespace Tests\Feature;

use App\Models\EventSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\EventFixture;
use Tests\TestCase;

class FaqTest extends TestCase
{
    use DatabaseMigrations, EventFixture;

    public function test_all_faqs_can_be_edited_added_deleted_and_emptied_independently_of_information(): void
    {
        $this->actingAs($this->admin());
        $defaults = EventSetting::findOrFail(1)->faqs;
        $this->assertCount(10, $defaults);
        $this->get('/admin/faq')->assertInertia(fn (Assert $page) => $page
            ->component('Admin')->where('section', 'faqs')->where('settings.faqs', $defaults));

        $updated = array_slice($defaults, 1);
        $updated[0] = ['question' => 'Pertanyaan bawaan diubah?', 'answer' => 'Jawaban yang telah diperbarui.'];
        $updated[] = ['question' => 'Pertanyaan tambahan?', 'answer' => '<script>alert("uji")</script> tetap teks biasa.'];
        $this->put('/admin/faq', ['faqs' => $updated, 'reservation_minutes' => 59, 'contact' => 'Tidak boleh berubah'])
            ->assertSessionHasNoErrors()->assertRedirect('/admin/faq')->assertSessionHas('message', 'FAQ disimpan.');
        $this->assertSame($updated, EventSetting::findOrFail(1)->faqs);
        $this->assertSame(3, EventSetting::findOrFail(1)->reservation_minutes);
        $this->assertNull(EventSetting::findOrFail(1)->contact);
        $this->get('/')->assertInertia(fn (Assert $page) => $page->where('settings.faqs', $updated));
        $this->assertDatabaseHas('audits', ['action' => 'faqs.updated', 'subject' => '1']);

        $this->put('/admin/informasi', ['reservation_minutes' => 12, 'jersey_sizes' => ['M'], 'contacts' => [['name' => 'Kontak sintetis', 'whatsapp' => '081234567890']], 'faqs' => $defaults])
            ->assertSessionHasNoErrors()->assertRedirect('/admin/informasi');
        $this->assertSame($updated, EventSetting::findOrFail(1)->faqs);
        $this->put('/admin/faq', ['faqs' => []])->assertSessionHasNoErrors()->assertRedirect('/admin/faq');
        $this->get('/')->assertInertia(fn (Assert $page) => $page->where('settings.faqs', []));
        $this->get('/admin/faq')->assertInertia(fn (Assert $page) => $page->where('settings.faqs', []));
        $this->assertSame('Kontak sintetis', EventSetting::findOrFail(1)->contacts[0]['name']);
        $this->assertSame(12, EventSetting::findOrFail(1)->reservation_minutes);
    }

    public function test_migration_preserves_every_legacy_faq_and_other_settings(): void
    {
        $existing = array_fill(0, 30, ['question' => 'FAQ panitia lama?', 'answer' => 'Jawaban panitia dipertahankan.']);
        $settings = EventSetting::findOrFail(1);
        $settings->update(['faqs' => $existing, 'contact' => 'Kontak sintetis', 'reservation_minutes' => 17]);
        $before = $settings->fresh()->getRawOriginal();
        $migration = require database_path('migrations/2026_11_03_000006_move_default_faqs_to_database.php');
        $migration->up();
        $after = $settings->fresh();
        $this->assertCount(35, $after->faqs);
        $this->assertSame($existing, array_slice($after->faqs, 5));
        $this->assertSame('Apakah tiket acara ini gratis?', $after->faqs[0]['question']);
        foreach ($before as $key => $value) {
            if ($key !== 'faqs') {
                $this->assertSame($value, $after->getRawOriginal($key));
            }
        }
        $this->actingAs($this->admin())->put('/admin/faq', ['faqs' => $after->faqs])->assertSessionHasNoErrors();
        $migration->down();
        $this->assertSame($after->faqs, $settings->fresh()->faqs);
    }

    public function test_invalid_faqs_return_to_the_faq_page_without_overwriting_content(): void
    {
        $this->actingAs($this->admin());
        $before = EventSetting::findOrFail(1)->faqs;
        foreach ([
            [[], 'faqs'],
            [['faqs' => null], 'faqs'],
            [['faqs' => [['question' => '   ', 'answer' => 'Jawaban']]], 'faqs.0.question'],
            [['faqs' => [['question' => 'Pertanyaan', 'answer' => '']]], 'faqs.0.answer'],
            [['faqs' => [['question' => str_repeat('q', 301), 'answer' => 'Jawaban']]], 'faqs.0.question'],
            [['faqs' => [['question' => 'Pertanyaan', 'answer' => str_repeat('a', 3001)]]], 'faqs.0.answer'],
            [['faqs' => array_fill(0, 101, ['question' => 'Pertanyaan', 'answer' => 'Jawaban'])], 'faqs'],
            [['faqs' => [['question' => 'Pertanyaan', 'answer' => 'Jawaban', 'unexpected' => true]]], 'faqs.0'],
        ] as [$payload, $field]) {
            $this->put('/admin/faq', $payload)->assertRedirect('/admin/faq')->assertSessionHasErrors($field);
            $this->assertSame($before, EventSetting::findOrFail(1)->faqs);
        }
        $this->assertDatabaseMissing('audits', ['action' => 'faqs.updated']);
    }

    public function test_only_active_admins_can_manage_faqs(): void
    {
        $this->get('/admin/faq')->assertRedirect('/masuk');
        $this->put('/admin/faq', ['faqs' => []])->assertRedirect('/masuk');
        $before = EventSetting::findOrFail(1)->faqs;
        foreach (['race_pack', 'booth', 'admin'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role, 'active' => $role !== 'admin']));
            $this->get('/admin/faq')->assertForbidden();
            $this->put('/admin/faq', ['faqs' => []])->assertForbidden();
        }
        $this->assertSame($before, EventSetting::findOrFail(1)->faqs);
        $this->assertDatabaseMissing('audits', ['action' => 'faqs.updated']);
    }
}
