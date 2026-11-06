<?php

namespace Tests\Feature;

use App\Models\Reservation;
use App\Models\Submission;
use App\Models\Ticket;
use App\Services\ParticipantName;
use App\Services\Registration;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\EventFixture;
use Tests\TestCase;

class ParticipantNameTest extends TestCase
{
    use DatabaseMigrations, EventFixture;

    public function test_server_detection_matches_shared_cases_without_changing_legitimate_names(): void
    {
        foreach (json_decode(file_get_contents(base_path('tests/Support/participant-names.json')), true, 512, JSON_THROW_ON_ERROR) as $case) {
            $name = $case['name'];
            unset($case['name']);
            $this->assertSame($case, ParticipantName::inspect($name), $name);
        }
    }

    public function test_public_and_invitation_confirmations_reject_titles_without_consuming_bib_or_extending_holds(): void
    {
        [$institution, $batch, $public] = $this->fixture();
        [, $token, , $invited] = $this->invitationFixture($batch, $institution);
        $service = app(Registration::class);
        foreach ([$public, $invited[0]] as $index => $allocation) {
            $invitation = $index === 1;
            if ($invitation) {
                $this->get('/undangan/'.$token)->assertRedirect('/daftar-undangan');
            }
            $path = $invitation ? '/daftar-undangan' : '/daftar';
            $this->get($path)->assertInertia(fn (Assert $page) => $page->where('name_policy', ParticipantName::policy()));
            if ($invitation) {
                $this->legacyInvitationHold($this->input($institution, $allocation, $index + 1))->assertSessionHasNoErrors();
            } else {
                $this->post('/reservasi', $this->input($institution, $allocation, $index + 1))->assertSessionHasNoErrors();
            }
            $hold = Reservation::where('allocation_id', $allocation->id)->sole();
            $before = $hold->getRawOriginal();
            $bib = $institution->fresh()->last_bib;
            foreach (['H.Rifqi Muhammad Hamzah Skom', 'Rifqi Muhammad Hamzah, S.Kom', 'H. Rifqi Muhammad Hamzah S.Kom, M.Kom, Ph.D'] as $name) {
                $this->from($path)->post('/reservasi/'.$hold->id.'/konfirmasi', [...$this->answers(), 'name' => $name, 'name_initial_confirmed' => true])
                    ->assertSessionHasErrors('name');
                $this->assertSame($before, $hold->fresh()->getRawOriginal());
                $this->assertSame($bib, $institution->fresh()->last_bib);
                $this->assertSame($index, Ticket::count());
                $this->assertSame(1, $service->counts($allocation)['held']);
            }
            $response = $this->post('/reservasi/'.$hold->id.'/konfirmasi', [...$this->answers(), 'name' => 'Rifqi Muhammad Hamzah'])->assertSessionHasNoErrors();
            $submission = Submission::where('reservation_id', $hold->id)->sole();
            $response->assertRedirect('/pendaftaran/'.$submission->id);
            $ticket = $this->approveSubmitted($hold->id);
            $this->assertSame('Rifqi Muhammad Hamzah', $ticket->name);
            $this->assertSame('Rifqi Muhammad Hamzah', $ticket->private_data['name']);
            $this->post('/reservasi/'.$hold->id.'/konfirmasi', [...$this->answers(), 'name' => 'Rifqi Muhammad Hamzah'])->assertSessionHasNoErrors();
            $this->assertSame($index + 1, Ticket::count());
        }
    }

    public function test_service_requires_explicit_initial_confirmation_and_preserves_the_entered_name(): void
    {
        [$institution, , $allocation] = $this->fixture();
        $service = app(Registration::class);
        $hold = $service->reserve($this->input($institution, $allocation), 'owner');
        foreach ([
            ['name' => 'H. Abdullah', 'field' => 'name_initial_confirmed'],
            ['name' => 'H. Abdullah', 'name_initial_confirmed' => 'yes', 'field' => 'name_initial_confirmed'],
            ['name' => 'H. Abdullah S.Kom', 'name_initial_confirmed' => true, 'field' => 'name'],
        ] as $case) {
            $field = $case['field'];
            unset($case['field']);
            try {
                $this->issue($service, $hold->id, 'owner', [...$this->answers(), ...$case]);
                $this->fail('Nama tanpa koreksi/konfirmasi diterima.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey($field, $exception->errors());
            }
            $this->assertSame(0, $institution->fresh()->last_bib);
            $this->assertDatabaseCount('tickets', 0);
        }
        $ticket = $this->issue($service, $hold->id, 'owner', [...$this->answers(), 'name' => 'H. Abdullah', 'name_initial_confirmed' => true]);
        $this->assertSame('H. Abdullah', $ticket->name);
        $this->assertArrayNotHasKey('name_initial_confirmed', $ticket->private_data);
        $this->assertSame($ticket->id, $this->issue($service, $hold->id, 'owner', [...$this->answers(), 'name' => 'Dr. H. Abdullah S.Kom'])->id);
        $this->assertSame('520001', $ticket->bib);
    }
}
