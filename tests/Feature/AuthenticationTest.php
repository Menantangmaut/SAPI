<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_can_view_login_and_is_redirected_from_protected_dashboard(): void
    {
        $this->get(route('login'))->assertOk();

        $this->get(route('admin.dashboard'))->assertRedirect(route('login'));
    }

    public function test_employee_can_sign_in_to_employee_dashboard(): void
    {
        $employee = User::factory()->create([
            'role' => UserRole::Employee->value,
            'password' => 'SecurePass123',
        ]);

        $this->post(route('login.store'), [
            'email' => $employee->email,
            'password' => 'SecurePass123',
        ])->assertRedirect(route('employee.dashboard'));

        $this->assertAuthenticatedAs($employee);
    }

    public function test_administrator_can_sign_in_to_administrator_dashboard(): void
    {
        $administrator = User::factory()->create([
            'role' => UserRole::Administrator->value,
            'password' => 'SecurePass123',
        ]);

        $this->post(route('login.store'), [
            'email' => $administrator->email,
            'password' => 'SecurePass123',
        ])->assertRedirect(route('admin.dashboard'));
    }

    public function test_employee_is_forbidden_from_administrator_dashboard(): void
    {
        $employee = User::factory()->create(['role' => UserRole::Employee->value]);

        $this->actingAs($employee)
            ->get(route('admin.dashboard'))
            ->assertForbidden();
    }

    public function test_administrator_is_forbidden_from_employee_dashboard(): void
    {
        $administrator = User::factory()->create(['role' => UserRole::Administrator->value]);

        $this->actingAs($administrator)
            ->get(route('employee.dashboard'))
            ->assertForbidden();
    }

    public function test_administrator_dashboard_displays_database_backed_employee_count(): void
    {
        User::factory()->count(2)->create(['role' => UserRole::Employee->value]);
        $administrator = User::factory()->create(['role' => UserRole::Administrator->value]);

        $this->actingAs($administrator)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Pegawai aktif')
            ->assertSee('2');
    }

    public function test_employee_dashboard_displays_the_signed_in_users_information(): void
    {
        $employee = User::factory()->create(['name' => 'Pegawai SAPI']);

        $this->actingAs($employee)
            ->get(route('employee.dashboard'))
            ->assertOk()
            ->assertSee('Pegawai SAPI')
            ->assertSee('Belum ada pencatatan presensi');
    }

    public function test_user_can_log_out_and_session_is_cleared(): void
    {
        $employee = User::factory()->create();

        $this->actingAs($employee)
            ->post(route('logout'))
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_invalid_credentials_return_a_clear_validation_error(): void
    {
        $this->from(route('login'))
            ->post(route('login.store'), ['email' => 'unknown@example.com', 'password' => 'wrong'])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['email' => 'Email atau kata sandi yang Anda masukkan tidak sesuai.']);
    }
}
