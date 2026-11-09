<?php

namespace Tests\Feature;

use App\Models\Audit;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AccountTest extends TestCase
{
    use DatabaseMigrations;

    private function payload(): array
    {
        return ['name' => 'Nama baru sintetis', 'email' => 'baru@example.test', 'current_password' => 'LamaSintetis123', 'password' => '', 'password_confirmation' => ''];
    }

    private function user(string $role = 'admin'): User
    {
        return User::factory()->create(['role' => $role, 'active' => true, 'password' => 'LamaSintetis123']);
    }

    public function test_every_active_staff_role_can_edit_only_their_own_account(): void
    {
        $other = $this->user();
        $before = $other->fresh()->getRawOriginal();
        foreach (['admin', 'race_pack', 'booth'] as $role) {
            $user = $this->user($role);
            $password = $user->password;
            $this->actingAs($user)->get('/akun')->assertInertia(fn (Assert $page) => $page
                ->component('Account')->where('account', $user->only('name', 'email'))
                ->missing('account.password')->missing('account.remember_token'));
            $this->put('/akun', [...$this->payload(), 'email' => $role.'@example.test', 'id' => $other->id, 'role' => 'admin', 'active' => false])
                ->assertRedirect('/akun')->assertSessionHasNoErrors()->assertSessionHas('message', 'Pengaturan akun berhasil disimpan.');
            $fresh = $user->fresh();
            $this->assertSame('Nama baru sintetis', $fresh->name);
            $this->assertSame($role.'@example.test', $fresh->email);
            $this->assertSame($role, $fresh->role);
            $this->assertTrue($fresh->active);
            $this->assertSame($password, $fresh->password);
            $this->assertDatabaseHas('audits', ['user_id' => $user->id, 'action' => 'account.updated', 'subject' => (string) $user->id]);
        }
        $this->assertSame($before, $other->fresh()->getRawOriginal());
    }

    public function test_password_change_is_hashed_confirmed_and_can_be_used_to_log_in(): void
    {
        $user = $this->user();
        $user->forceFill(['remember_token' => str_repeat('a', 60)])->save();
        $this->actingAs($user)->put('/akun', [...$this->payload(), 'password' => 'BaruSintetis123', 'password_confirmation' => 'BaruSintetis123'])
            ->assertRedirect('/akun')->assertSessionHasNoErrors();
        $fresh = $user->fresh();
        $this->assertTrue(Hash::check('BaruSintetis123', $fresh->password));
        $this->assertFalse(Hash::check('LamaSintetis123', $fresh->password));
        $this->assertNotSame(str_repeat('a', 60), $fresh->remember_token);
        $this->post('/keluar')->assertRedirect('/masuk');
        $this->post('/masuk', ['email' => 'baru@example.test', 'password' => 'BaruSintetis123'])
            ->assertRedirect('/panel')->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($fresh);
        $audit = Audit::where('action', 'account.updated')->firstOrFail();
        $this->assertStringNotContainsString('BaruSintetis123', $audit->toJson());
        $this->assertStringNotContainsString('LamaSintetis123', $audit->toJson());
    }

    public function test_wrong_or_outdated_current_password_cannot_change_any_data_or_be_flashed(): void
    {
        $user = $this->user();
        $this->actingAs($user);
        $user->newQuery()->whereKey($user->id)->update(['password' => Hash::make('TerkiniSintetis123')]);
        $before = $user->fresh()->getRawOriginal();
        $this->put('/akun', [...$this->payload(), 'password' => 'BaruSintetis123', 'password_confirmation' => 'BaruSintetis123'])
            ->assertRedirect('/akun')->assertSessionHasErrors('current_password')
            ->assertSessionMissing('_old_input.current_password')->assertSessionMissing('_old_input.password')
            ->assertSessionMissing('_old_input.password_confirmation');
        $this->assertSame($before, $user->fresh()->getRawOriginal());
        $this->assertDatabaseMissing('audits', ['action' => 'account.updated']);
    }

    public function test_invalid_profile_password_and_confirmation_preserve_account(): void
    {
        $user = $this->user();
        $before = $user->fresh()->getRawOriginal();
        $taken = $this->user();
        $this->actingAs($user);
        foreach ([
            [['name' => ''], 'name'],
            [['email' => 'tidak-valid'], 'email'],
            [['email' => $taken->email], 'email'],
            [['current_password' => ''], 'current_password'],
            [['password' => 'pendek1', 'password_confirmation' => 'pendek1'], 'password'],
            [['password' => 'TanpaAngkaPanjang', 'password_confirmation' => 'TanpaAngkaPanjang'], 'password'],
            [['password' => 'BaruSintetis123', 'password_confirmation' => 'BedaSintetis123'], 'password'],
        ] as [$changes, $field]) {
            $this->put('/akun', [...$this->payload(), ...$changes])->assertRedirect('/akun')->assertSessionHasErrors($field);
            $this->assertSame($before, $user->fresh()->getRawOriginal());
        }
        $this->assertDatabaseMissing('audits', ['action' => 'account.updated']);
    }

    public function test_guest_inactive_or_unrecognized_roles_cannot_manage_accounts(): void
    {
        $this->get('/akun')->assertRedirect('/masuk');
        $this->put('/akun', $this->payload())->assertRedirect('/masuk');
        foreach ([['role' => 'admin', 'active' => false], ['role' => 'other', 'active' => true]] as $attributes) {
            $user = User::factory()->create($attributes);
            $this->actingAs($user)->get('/akun')->assertForbidden();
            $this->put('/akun', $this->payload())->assertForbidden();
        }
        $this->assertDatabaseMissing('audits', ['action' => 'account.updated']);
    }

    public function test_email_claimed_after_validation_returns_an_error_and_rolls_back(): void
    {
        $user = $this->user();
        $other = $this->user();
        $before = $user->fresh()->getRawOriginal();
        $claimed = false;
        DB::listen(function (QueryExecuted $query) use ($other, &$claimed) {
            if (! $claimed && str_contains($query->sql, '"users"') && str_contains($query->sql, 'for update')) {
                $claimed = true;
                User::whereKey($other->id)->update(['email' => 'baru@example.test']);
            }
        });
        $this->actingAs($user)->put('/akun', $this->payload())
            ->assertRedirect('/akun')->assertSessionHasErrors('email');
        $this->assertTrue($claimed);
        $this->assertSame($before, $user->fresh()->getRawOriginal());
        $this->assertDatabaseMissing('audits', ['action' => 'account.updated']);
    }
}
