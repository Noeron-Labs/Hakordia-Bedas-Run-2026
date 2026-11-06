<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use DatabaseMigrations;

    public function test_wrong_credentials_and_inactive_accounts_return_to_login_with_the_same_error_without_referer(): void
    {
        $password = bin2hex(random_bytes(12));
        $active = User::factory()->create(['role' => 'admin', 'active' => true, 'password' => $password]);
        $inactive = User::factory()->create(['role' => 'admin', 'active' => false, 'password' => $password]);
        foreach ([['email' => 'unknown@example.test', 'password' => $password], ['email' => $active->email, 'password' => 'wrong-password'], ['email' => $inactive->email, 'password' => $password]] as $credentials) {
            $this->get('/')->assertOk();
            $this->post('/masuk', $credentials)->assertRedirect('/masuk')
                ->assertSessionHasErrors(['email' => 'Email atau kata sandi salah.'])
                ->assertSessionHas('_old_input.email', $credentials['email'])
                ->assertSessionMissing('_old_input.password');
            $this->assertGuest();
        }
    }

    public function test_invalid_fields_return_to_login_even_with_a_home_referer(): void
    {
        $this->from('/')->post('/masuk', ['email' => 'invalid-email', 'password' => ''])
            ->assertRedirect('/masuk')->assertSessionHasErrors(['email', 'password']);
        $this->assertGuest();
    }

    public function test_json_login_failure_keeps_validation_status_and_message(): void
    {
        $this->postJson('/masuk', ['email' => 'unknown@example.test', 'password' => 'wrong-password'])
            ->assertUnprocessable()->assertJsonPath('errors.email.0', 'Email atau kata sandi salah.');
        $this->assertGuest();
    }

    public function test_valid_active_account_still_logs_in_and_reaches_the_panel(): void
    {
        $password = bin2hex(random_bytes(12));
        $user = User::factory()->create(['role' => 'admin', 'active' => true, 'password' => $password]);
        $this->from('/')->post('/masuk', ['email' => $user->email, 'password' => $password])
            ->assertRedirect('/panel')->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($user);
        $this->get('/panel')->assertOk();
    }
}
