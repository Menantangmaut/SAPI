<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\EmployeeProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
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
            'email' => 'pegawai@example.test',
            'password' => 'SecurePass123',
        ]);
        EmployeeProfile::query()->create(['user_id' => $employee->id, 'employee_number' => 'EMP-LOGIN-1']);

        $this->post(route('login.store'), [
            'identifier' => 'EMP-LOGIN-1',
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
            'identifier' => $administrator->email,
            'password' => 'SecurePass123',
        ])->assertRedirect(route('admin.dashboard'));
    }

    public function test_employee_cannot_sign_in_using_email_instead_of_employee_number(): void
    {
        $employee = User::factory()->create([
            'role' => UserRole::Employee->value,
            'email' => 'pegawai@example.test',
            'password' => 'SecurePass123',
        ]);
        EmployeeProfile::query()->create(['user_id' => $employee->id, 'employee_number' => 'EMP-LOGIN-2']);

        $this->post(route('login.store'), [
            'identifier' => $employee->email,
            'password' => 'SecurePass123',
        ])->assertSessionHasErrors('identifier');

        $this->assertGuest();
    }

    public function test_administrator_cannot_sign_in_using_an_employee_number(): void
    {
        $administrator = User::factory()->create([
            'role' => UserRole::Administrator->value,
            'password' => 'SecurePass123',
        ]);
        EmployeeProfile::query()->create(['user_id' => $administrator->id, 'employee_number' => 'ADMIN-CODE']);

        $this->post(route('login.store'), [
            'identifier' => 'ADMIN-CODE',
            'password' => 'SecurePass123',
        ])->assertSessionHasErrors('identifier');

        $this->assertGuest();
    }

    public function test_console_administrator_recovery_creates_an_active_admin_and_logs_no_secret(): void
    {
        Log::spy();

        $this->artisan('sapi:make-admin')
            ->expectsQuestion('Nama administrator', 'Administrator Pemulihan')
            ->expectsQuestion('Alamat email', 'recovery-admin@example.test')
            ->expectsQuestion('Kata sandi (minimal 12 karakter)', 'RecoverySecure123')
            ->assertExitCode(0);

        $administrator = User::query()->where('email', 'recovery-admin@example.test')->firstOrFail();
        $this->assertSame(UserRole::Administrator->value, $administrator->role);
        $this->assertTrue($administrator->is_active);
        $this->assertTrue(Hash::check('RecoverySecure123', $administrator->password));
        Log::shouldHaveReceived('notice')->once()->with(
            'Administrator account created via sapi:make-admin.',
            ['administrator_user_id' => $administrator->id],
        );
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
            ->assertSee('Belum presensi');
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
            ->post(route('login.store'), ['identifier' => 'unknown@example.com', 'password' => 'wrong'])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['identifier' => 'Kode pegawai/email atau kata sandi yang Anda masukkan tidak sesuai.']);
    }
}
