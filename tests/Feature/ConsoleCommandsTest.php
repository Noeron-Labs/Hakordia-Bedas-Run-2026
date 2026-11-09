<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Registration;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Tests\Support\EventFixture;
use Tests\TestCase;

class ConsoleCommandsTest extends TestCase
{
    use DatabaseMigrations, EventFixture;

    public function test_create_admin_and_legacy_alias_create_active_admins_with_hashed_passwords(): void
    {
        foreach (['create:admin', 'app:create-admin'] as $index => $command) {
            $email = "admin{$index}@example.test";
            $this->artisan($command)
                ->expectsQuestion('Nama admin', 'Admin Uji Sintetis')
                ->expectsQuestion('Email admin', $email)
                ->expectsQuestion('Kata sandi (minimal 12 karakter, huruf dan angka)', 'AdminSintetis123')
                ->expectsOutput('Admin dibuat.')
                ->assertSuccessful();

            $user = User::where('email', $email)->sole();
            $this->assertSame('admin', $user->role);
            $this->assertTrue($user->active);
            $this->assertNotSame('AdminSintetis123', $user->password);
            $this->assertTrue(Hash::check('AdminSintetis123', $user->password));
        }
    }

    public function test_create_admin_rejects_invalid_fields_and_duplicate_email(): void
    {
        $existing = $this->admin();
        foreach ([['', 'bukan-email', 'pendek'], ['Admin Uji', $existing->email, 'AdminSintetis123']] as [$name, $email, $password]) {
            $this->artisan('create:admin')
                ->expectsQuestion('Nama admin', $name)
                ->expectsQuestion('Email admin', $email)
                ->expectsQuestion('Kata sandi (minimal 12 karakter, huruf dan angka)', $password)
                ->assertFailed();
        }

        $this->assertDatabaseCount('users', 1);
        $this->assertSame($existing->password, $existing->fresh()->password);
    }

    public function test_declining_reset_preserves_data(): void
    {
        $admin = $this->admin();
        [$institution] = $this->fixture();
        $this->artisan('database:reset')
            ->expectsConfirmation('Hapus seluruh data dan bangun ulang database?', 'no')
            ->expectsOutput('Reset dibatalkan.')
            ->assertFailed();

        $this->assertDatabaseHas('users', ['id' => $admin->id]);
        $this->assertDatabaseHas('institutions', ['id' => $institution->id]);
    }

    public function test_noninteractive_reset_defaults_to_cancellation(): void
    {
        $admin = $this->admin();
        $this->withoutMockingConsoleOutput();

        $this->assertSame(1, Artisan::call('database:reset', ['--no-interaction' => true]));
        $this->assertDatabaseHas('users', ['id' => $admin->id]);
    }

    public function test_confirmed_reset_removes_operational_data_and_rebuilds_initial_metadata(): void
    {
        $this->admin();
        [$institution, , $allocation] = $this->fixture();
        $service = app(Registration::class);
        $reservation = $service->reserve($this->input($institution, $allocation), 'console-test');
        $this->issue($service, $reservation->id, 'console-test', $this->answers());
        $this->assertDatabaseCount('tickets', 1);

        $this->artisan('database:reset')
            ->expectsConfirmation('Hapus seluruh data dan bangun ulang database?', 'yes')
            ->expectsOutput('Database direset. Jalankan php artisan create:admin untuk membuat admin baru.')
            ->assertSuccessful();

        foreach (['users', 'institutions', 'batches', 'allocations', 'identities', 'reservations', 'tickets', 'pickups', 'booths', 'booth_entries'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        $this->assertDatabaseCount('activities', 3);
        $this->assertDatabaseCount('participant_types', 2);
        $this->assertDatabaseHas('participant_types', ['code' => 'public', 'name' => 'Umum']);
        $this->assertDatabaseHas('participant_types', ['code' => 'internal', 'name' => 'Undangan']);
        $this->assertDatabaseCount('event_settings', 1);
        $defaults = require config_path('event_defaults.php');
        $this->assertSame($defaults, \App\Models\EventSetting::findOrFail(1)->only(array_keys($defaults)));
    }
}
