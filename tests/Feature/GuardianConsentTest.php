<?php

namespace Tests\Feature;

use App\Models\Reservation;
use App\Models\Submission;
use App\Models\Ticket;
use App\Models\User;
use App\Services\GuardianConsent;
use App\Services\Registration;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\EventFixture;
use Tests\TestCase;

class GuardianConsentTest extends TestCase
{
    use DatabaseMigrations, EventFixture;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function document(string $name = 'surat.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\nSurat sintetis untuk pengujian, bukan data peserta.\n%%EOF");
    }

    public function test_age_is_measured_on_event_date_including_seventeenth_birthday(): void
    {
        foreach (['2009-12-13' => true, '2009-12-12' => false, '2009-12-11' => false, '2000-01-01' => false] as $date => $expected) {
            $this->assertSame($expected, GuardianConsent::required($date));
        }
    }

    public function test_public_submission_requires_file_server_side_and_redirects_back_to_registration(): void
    {
        [$i, , $a] = $this->fixture();
        $this->post('/reservasi', $this->input($i, $a))->assertSessionHasNoErrors();
        $hold = Reservation::sole();
        $this->post('/reservasi/'.$hold->id.'/konfirmasi', [...$this->answers(), 'birth_date' => '2010-01-01'])
            ->assertRedirect('/daftar')->assertSessionHasErrors('guardian_consent');
        $this->assertDatabaseCount('submissions', 0);
        $this->assertSame('held', $hold->fresh()->status);
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->post('/reservasi/'.$hold->id.'/konfirmasi', [...$this->answers(), 'birth_date' => '2010-01-01', 'guardian_consent' => $this->document()])->assertSessionHasNoErrors();
        $submission = Submission::sole();
        $path = $submission->private_data['guardian_document']['path'];
        $this->assertStringStartsWith('guardian-consents/', $path);
        $this->assertStringNotContainsString('%PDF', Storage::disk('local')->get($path));
        $this->assertStringStartsWith('%PDF', Crypt::decryptString(Storage::disk('local')->get($path)));
        $this->assertArrayNotHasKey('guardian_consent', $submission->private_data);
        $this->assertDatabaseCount('tickets', 0);
        $this->post('/reservasi/'.$hold->id.'/konfirmasi', $this->answers())->assertRedirect('/pendaftaran/'.$submission->id);
        $this->assertCount(1, Storage::disk('local')->allFiles());
    }

    public function test_invitation_pair_requires_each_child_document_and_never_leaves_half_a_package(): void
    {
        [$i, $batch] = $this->fixture();
        [, $token, $grant, $a] = $this->invitationFixture($batch, $i);
        $this->get('/undangan/'.$token);
        $data = [...$this->input($i, $a[1]), ...$this->answers(), 'birth_date' => '2010-01-01', 'guardian_consent' => $this->document(), 'is_disabled' => true, 'has_companion' => true,
            'companion' => [...$this->answers(), 'name' => 'Pendamping Sintetis', 'birth_date' => '2011-01-01', 'nik' => '0000000000000002', 'whatsapp' => '081234567892']];
        $this->post('/reservasi-undangan', $data)->assertRedirect('/daftar-undangan')->assertSessionHasErrors('companion.guardian_consent');
        $this->assertDatabaseCount('reservations', 0);
        $this->assertDatabaseCount('submissions', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
        $data['companion']['guardian_consent'] = $this->document();
        $this->post('/reservasi-undangan', $data)->assertSessionHasNoErrors();
        $root = Submission::where('name', $data['name'])->sole();
        $members = $root->package();
        $this->assertCount(2, $members);
        $this->assertCount(2, Storage::disk('local')->allFiles());
        $this->assertNotSame($members[0]->private_data['guardian_document']['path'], $members[1]->private_data['guardian_document']['path']);
        app(Registration::class)->approve($root->id, $this->admin());
        $this->assertDatabaseCount('tickets', 2);
        foreach (Ticket::all() as $ticket) {
            $this->assertArrayNotHasKey('guardian_document', $ticket->private_data);
        }
        $this->post('/reservasi-undangan', $data)->assertRedirect('/pendaftaran/'.$root->id);
        $this->assertCount(2, Storage::disk('local')->allFiles());
    }

    public function test_failed_second_member_cleans_both_files_and_rolls_back_bibs_and_name(): void
    {
        [$i, $batch] = $this->fixture();
        [$invitation, , $grant, $a] = $this->invitationFixture($batch, $i);
        $invitation->update(['draft_data' => ['name' => 'Nama Admin Sintetis']]);
        $data = [...$this->input($i, $a[1]), ...$this->answers(), 'birth_date' => '2010-01-01', 'guardian_consent' => $this->document(), 'is_disabled' => true, 'has_companion' => true,
            'companion' => [...$this->answers(), 'birth_date' => '2011-01-01', 'guardian_consent' => $this->document(), 'jersey_size' => 'INVALID', 'nik' => '0000000000000002', 'whatsapp' => '081234567892']];
        try {
            app(Registration::class)->submitInvitation($data, 'owner', $grant);
            $this->fail('Paket invalid harus ditolak.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('registration', $error->errors());
        }
        $this->assertDatabaseCount('submissions', 0);
        $this->assertDatabaseCount('reservations', 0);
        $this->assertDatabaseCount('bib_numbers', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertSame('Nama Admin Sintetis', $invitation->fresh()->draft_data['name']);
    }

    public function test_adult_on_event_day_needs_no_file_and_untrusted_document_metadata_is_ignored(): void
    {
        [$i, , $a] = $this->fixture();
        $s = app(Registration::class);
        $hold = $s->reserve($this->input($i, $a), 'owner');
        $sub = $s->submit($hold->id, 'owner', [...$this->answers(), 'birth_date' => '2009-12-12', 'guardian_document' => ['path' => 'forged']]);
        $this->assertArrayNotHasKey('guardian_document', $sub->private_data);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_file_type_size_and_forged_metadata_cannot_bypass_minor_requirement(): void
    {
        [$i, , $a] = $this->fixture();
        $s = app(Registration::class);
        $hold = $s->reserve($this->input($i, $a), 'owner');
        $html = UploadedFile::fake()->createWithContent('evil.pdf', '<html>Not a PDF</html>');
        $spoof = new UploadedFile($html->getPathname(), 'evil.pdf', 'application/pdf', null, true);
        foreach ([null, $spoof, UploadedFile::fake()->create('large.pdf', 5121, 'application/pdf'), $this->document('file.php')] as $file) {
            try {
                $s->submit($hold->id, 'owner', [...$this->answers(), 'birth_date' => '2010-01-01', 'guardian_consent' => $file, 'guardian_document' => ['path' => 'forged']]);
                $this->fail('Berkas invalid harus ditolak: '.($file?->getClientOriginalName() ?? 'tanpa berkas'));
            } catch (ValidationException $error) {
                $this->assertArrayHasKey('guardian_consent', $error->errors());
            }
        }
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertDatabaseCount('submissions', 0);
    }

    public function test_jpg_png_and_exact_five_mb_limit_are_accepted(): void
    {
        [$i, , $a] = $this->fixture();
        $s = app(Registration::class);
        foreach (['jpg', 'png'] as $index => $extension) {
            $hold = $s->reserve($this->input($i, $a, $index + 1), 'owner'.$index);
            $image = UploadedFile::fake()->image('surat.'.$extension)->size(5120);
            $sub = $s->submit($hold->id, 'owner'.$index, [...$this->answers(), 'birth_date' => '2010-01-01', 'guardian_consent' => $image]);
            $this->assertSame($extension === 'jpg' ? 'image/jpeg' : 'image/png', $sub->private_data['guardian_document']['mime']);
        }
        $this->assertCount(2, Storage::disk('local')->allFiles());
    }

    public function test_document_download_is_admin_only_audited_and_never_exposed_on_public_ticket(): void
    {
        [$i, , $a] = $this->fixture();
        $s = app(Registration::class);
        $sub = $s->submit($s->reserve($this->input($i, $a), 'owner')->id, 'owner', [...$this->answers(), 'birth_date' => '2010-01-01', 'guardian_consent' => $this->document()]);
        $url = '/admin/validasi/'.$sub->id.'/surat-wali';
        $this->get($url)->assertRedirect('/masuk');
        foreach (['race_pack', 'booth'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role, 'active' => true]))->get($url)->assertForbidden();
        }
        $this->actingAs(User::factory()->create(['role' => 'admin', 'active' => false]))->get($url)->assertForbidden();
        $this->actingAs($this->admin())->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertHeader('Content-Disposition', 'attachment; filename="surat-persetujuan-wali.pdf"')->assertHeader('Cache-Control', 'no-store, private');
        $this->assertDatabaseHas('audits', ['action' => 'guardian_consent.downloaded', 'subject' => $sub->id]);
        $this->get('/admin/detail-validasi/'.$sub->id)->assertInertia(fn (Assert $p) => $p->where('submission.members.0.guardian_consent_url', $url)->missing('submission.members.0.answers.guardian_document'));
        $this->getJson('/admin/validasi/'.$sub->id)->assertJsonMissingPath('answers.guardian_document');
        $this->get('/admin/detail-peserta/'.$sub->id)->assertInertia(fn (Assert $p) => $p->where('guardian_consent_url', $url));
        $ticket = $s->approve($sub->id, $this->admin());
        $this->get('/tiket/'.$ticket->access_token)->assertDontSee('surat-wali')->assertDontSee('guardian_document');
        $this->get('/admin/detail-peserta/'.$ticket->id)->assertInertia(fn (Assert $p) => $p->where('guardian_consent_url', $url));
        $this->get('/admin/peserta')->assertDontSee('guardian-consents/');
    }

    public function test_orphan_cleanup_keeps_pending_rejected_and_new_files(): void
    {
        [$i, , $a] = $this->fixture();
        $s = app(Registration::class);
        $sub = $s->submit($s->reserve($this->input($i, $a), 'owner')->id, 'owner', [...$this->answers(), 'birth_date' => '2010-01-01', 'guardian_consent' => $this->document()]);
        $disk = Storage::disk('local');
        $path = $sub->private_data['guardian_document']['path'];
        foreach ([$path, 'guardian-consents/orphan.enc', 'guardian-consents/new.enc'] as $file) {
            if ($file !== $path) {
                $disk->put($file, 'encrypted synthetic');
            }
            touch($disk->path($file), now()->subDays(2)->timestamp);
        }
        touch($disk->path('guardian-consents/new.enc'));
        $this->assertSame(1, app(GuardianConsent::class)->prune());
        $disk->assertExists([$path, 'guardian-consents/new.enc']);
        $s->reject($sub->id, $this->admin(), 'Alasan sintetis');
        $this->assertSame(0, app(GuardianConsent::class)->prune());
        $disk->assertExists($path);
    }
}
