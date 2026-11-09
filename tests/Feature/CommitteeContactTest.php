<?php

namespace Tests\Feature;

use App\Models\EventSetting;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\EventFixture;
use Tests\TestCase;

class CommitteeContactTest extends TestCase
{
    use DatabaseMigrations, EventFixture;

    public function test_admin_can_save_multiple_normalized_contacts_and_remove_them_all(): void
    {
        $this->actingAs($this->admin());
        $payload = ['reservation_minutes' => 3, 'jersey_sizes' => ['M']];
        $contacts = [
            ['name' => 'Panitia satu', 'whatsapp' => '0812 3456-7890'],
            ['name' => 'Panitia dua', 'whatsapp' => '+62 (812) 3456.7891'],
            ['name' => 'Panitia tiga', 'whatsapp' => '6281234567892'],
        ];
        $expected = array_map(fn ($contact, $index) => [...$contact, 'whatsapp' => '628123456789'.$index], $contacts, array_keys($contacts));
        $this->put('/admin/informasi', [...$payload, 'contacts' => $contacts])
            ->assertRedirect('/admin/informasi')->assertSessionHasNoErrors();
        $this->assertSame($expected, EventSetting::findOrFail(1)->contacts);
        foreach (['/', '/admin/informasi'] as $url) {
            $this->get($url)->assertInertia(fn (Assert $page) => $page->where('settings.contacts', $expected));
        }
        $this->assertDatabaseHas('audits', ['action' => 'settings.updated']);
        $this->put('/admin/informasi', [...$payload, 'contacts' => array_slice($expected, 1)])
            ->assertSessionHasNoErrors();
        $this->assertSame(array_slice($expected, 1), EventSetting::findOrFail(1)->contacts);
        $this->put('/admin/informasi', [...$payload, 'contacts' => []])->assertSessionHasNoErrors();
        $this->assertSame([], EventSetting::findOrFail(1)->contacts);
        $this->get('/')->assertInertia(fn (Assert $page) => $page->where('settings.contacts', []));
    }

    public function test_invalid_contact_list_cannot_partially_overwrite_saved_information(): void
    {
        $saved = [['name' => 'Panitia lama', 'whatsapp' => '6281234567890']];
        EventSetting::findOrFail(1)->update(['contacts' => $saved]);
        $this->actingAs($this->admin());
        $payload = ['reservation_minutes' => 3, 'jersey_sizes' => ['M']];
        foreach ([
            [[['name' => 'Panitia baru', 'whatsapp' => '']], 'contacts.0.whatsapp'],
            [[['name' => '', 'whatsapp' => '081234567890']], 'contacts.0.name'],
            [[['name' => 'Panitia baru', 'whatsapp' => 'https://wa.me/6281234567890']], 'contacts.0.whatsapp'],
            [[['name' => 'Panitia baru', 'whatsapp' => '123']], 'contacts.0.whatsapp'],
            [[['name' => 'Panitia baru', 'whatsapp' => str_repeat('1', 16)]], 'contacts.0.whatsapp'],
            [[['name' => 'Panitia baru', 'whatsapp' => ['081234567890']]], 'contacts.0.whatsapp'],
            [[...$saved, ['name' => 'Lengkap', 'whatsapp' => '081234567891', 'unexpected' => 'x']], 'contacts.1'],
            [[...$saved, ['name' => 'Tidak lengkap']], 'contacts.1.whatsapp'],
            [array_fill(0, 31, $saved[0]), 'contacts'],
            [['unexpected' => $saved[0]], 'contacts'],
            [null, 'contacts'],
        ] as [$contacts, $field]) {
            $this->put('/admin/informasi', [...$payload, 'contacts' => $contacts])
                ->assertRedirect('/admin/informasi')->assertSessionHasErrors($field);
            $this->assertSame($saved, EventSetting::findOrFail(1)->contacts);
        }
        $this->assertDatabaseMissing('audits', ['action' => 'settings.updated']);
    }

    public function test_new_storage_preserves_legacy_contact_and_does_not_restore_it_after_deletion(): void
    {
        $settings = EventSetting::findOrFail(1);
        $settings->update(['contact' => "Panitia lama\nInformasi tetap tersimpan", 'contact_whatsapp' => '6281234567890']);
        $migration = require database_path('migrations/2026_11_10_000023_add_committee_contacts.php');
        $migration->down();
        $before = $settings->fresh()->getRawOriginal();
        $migration->up();
        foreach ($before as $key => $value) {
            $this->assertSame($value, $settings->fresh()->getRawOriginal($key));
        }
        $this->assertNull($settings->fresh()->contacts);
        foreach (['/', '/admin/informasi'] as $url) {
            $this->actingAs($this->admin())->get($url)->assertInertia(fn (Assert $page) => $page
                ->where('settings.contacts', [['name' => "Panitia lama\nInformasi tetap tersimpan", 'whatsapp' => '6281234567890']]));
        }
        $settings->update(['contact_whatsapp' => null]);
        $this->assertSame([['name' => "Panitia lama\nInformasi tetap tersimpan", 'whatsapp' => null]], $settings->committeeContacts());
        $this->put('/admin/informasi', ['reservation_minutes' => 3, 'jersey_sizes' => ['M'], 'contacts' => []])->assertSessionHasNoErrors();
        $this->assertSame([], $settings->fresh()->committeeContacts());
        $this->put('/admin/informasi', ['reservation_minutes' => 4, 'jersey_sizes' => ['M']])->assertSessionHasNoErrors();
        $this->assertSame([], $settings->fresh()->committeeContacts());
    }
}
