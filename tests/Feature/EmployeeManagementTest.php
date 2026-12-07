<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Department;
use App\Models\EmployeeProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class EmployeeManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_feature_tests_use_an_isolated_sqlite_database(): void
    {
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertTrue(Schema::hasColumn('users', 'is_active'));
    }

    public function test_administrator_can_view_the_employee_list(): void
    {
        $administrator = $this->administrator();
        $this->employee('Daftar Pegawai', 'EMP-LIST');

        $this->actingAs($administrator)
            ->get(route('admin.employees.index'))
            ->assertOk()
            ->assertSee('Daftar Pegawai')
            ->assertSee('EMP-LIST');
    }

    public function test_administrator_can_create_employee_account_and_profile_in_one_request(): void
    {
        $administrator = $this->administrator();

        $this->actingAs($administrator)->post(route('admin.employees.store'), $this->employeeData())->assertRedirect();

        $user = User::query()->where('email', 'pegawai@example.test')->firstOrFail();
        $this->assertSame(UserRole::Employee->value, $user->role);
        $this->assertTrue($user->is_active);
        $this->assertTrue(Hash::check('InitialPass123', $user->password));
        $this->assertSame('EMP-100', $user->employeeProfile->employee_number);
        $this->assertSame('Operasional', $user->employeeProfile->department->name);
    }

    public function test_duplicate_email_is_rejected(): void
    {
        $administrator = $this->administrator();
        User::factory()->create(['email' => 'pegawai@example.test']);

        $this->actingAs($administrator)
            ->from(route('admin.employees.create'))
            ->post(route('admin.employees.store'), $this->employeeData())
            ->assertSessionHasErrors('email');
    }

    public function test_duplicate_employee_code_is_rejected(): void
    {
        $administrator = $this->administrator();
        $this->employee('Pegawai Lama', 'EMP-100');

        $this->actingAs($administrator)
            ->from(route('admin.employees.create'))
            ->post(route('admin.employees.store'), $this->employeeData())
            ->assertSessionHasErrors('employee_number');
    }

    public function test_administrator_can_update_employee_information(): void
    {
        $administrator = $this->administrator();
        $employee = $this->employee('Nama Lama', 'EMP-OLD');

        $this->actingAs($administrator)->put(route('admin.employees.update', $employee), [
            ...$this->employeeData(),
            'email' => $employee->email,
            'employee_number' => 'EMP-NEW',
            'name' => 'Nama Baru',
            'password' => '',
            'password_confirmation' => '',
        ])->assertRedirect(route('admin.employees.show', $employee));

        $this->assertDatabaseHas('users', ['id' => $employee->id, 'name' => 'Nama Baru']);
        $this->assertDatabaseHas('employee_profiles', ['user_id' => $employee->id, 'employee_number' => 'EMP-NEW']);
    }

    public function test_administrator_update_without_email_preserves_existing_email(): void
    {
        $administrator = $this->administrator();
        $employee = $this->employee('Email Tetap', 'EMP-EMAIL');
        $employee->update(['email' => 'pegawai-lama@example.test']);
        $payload = $this->employeeData();
        unset($payload['email']);
        $payload['employee_number'] = 'EMP-EMAIL-UPDATED';
        $payload['password'] = '';
        $payload['password_confirmation'] = '';

        $this->actingAs($administrator)
            ->put(route('admin.employees.update', $employee), $payload)
            ->assertRedirect(route('admin.employees.show', $employee));

        $this->assertSame('pegawai-lama@example.test', $employee->fresh()->email);
        $this->assertSame('EMP-EMAIL-UPDATED', $employee->employeeProfile->fresh()->employee_number);
    }

    public function test_administrator_update_validates_and_uniquely_checks_optional_email(): void
    {
        $administrator = $this->administrator();
        $employee = $this->employee('Email Target', 'EMP-EMAIL-TARGET');
        $otherEmployee = $this->employee('Email Existing', 'EMP-EMAIL-EXISTING');
        $payload = [...$this->employeeData(), 'password' => '', 'password_confirmation' => ''];

        $this->actingAs($administrator)->put(route('admin.employees.update', $employee), [
            ...$payload,
            'email' => 'not-an-email',
        ])->assertSessionHasErrors('email');

        $this->actingAs($administrator)->put(route('admin.employees.update', $employee), [
            ...$payload,
            'email' => null,
        ])->assertSessionHasErrors('email');

        $this->actingAs($administrator)->put(route('admin.employees.update', $employee), [
            ...$payload,
            'email' => $otherEmployee->email,
        ])->assertSessionHasErrors('email');

        $this->actingAs($administrator)->put(route('admin.employees.update', $employee), [
            ...$payload,
            'email' => 'pegawai-baru@example.test',
        ])->assertRedirect(route('admin.employees.show', $employee));

        $this->assertSame('pegawai-baru@example.test', $employee->fresh()->email);
    }

    public function test_administrator_cannot_create_employee_with_a_weak_password(): void
    {
        $administrator = $this->administrator();

        foreach (['Short123', 'weakpassword123', 'WEAKPASSWORD123', 'WeakPasswordXX'] as $password) {
            $this->actingAs($administrator)
                ->from(route('admin.employees.create'))
                ->post(route('admin.employees.store'), [
                    ...$this->employeeData(),
                    'password' => $password,
                    'password_confirmation' => $password,
                ])
                ->assertSessionHasErrors('password');
        }

        $this->assertDatabaseMissing('employee_profiles', ['employee_number' => 'EMP-100']);
    }

    public function test_administrator_can_deactivate_employee_without_deleting_profile_history(): void
    {
        $administrator = $this->administrator();
        $employee = $this->employee('Riwayat Utuh', 'EMP-HIST');
        $profileId = $employee->employeeProfile->id;

        $this->actingAs($administrator)->patch(route('admin.employees.status', $employee))->assertRedirect(route('admin.employees.index'));

        $this->assertDatabaseHas('users', ['id' => $employee->id, 'is_active' => false]);
        $this->assertDatabaseHas('employee_profiles', ['id' => $profileId, 'employee_number' => 'EMP-HIST']);
    }

    public function test_inactive_employee_cannot_log_in(): void
    {
        $employee = User::factory()->create(['email' => 'inactive@example.test', 'password' => 'SecurePass123', 'is_active' => false]);
        $employee->employeeProfile()->create(['employee_number' => 'EMP-INACTIVE']);

        $this->post(route('login.store'), ['identifier' => 'EMP-INACTIVE', 'password' => 'SecurePass123'])
            ->assertSessionHasErrors('identifier');

        $this->assertGuest();
    }

    public function test_administrator_can_reactivate_an_inactive_employee(): void
    {
        $administrator = $this->administrator();
        $employee = User::factory()->create(['role' => UserRole::Employee->value, 'is_active' => false]);

        $this->actingAs($administrator)->patch(route('admin.employees.status', $employee))->assertRedirect(route('admin.employees.index'));

        $this->assertTrue($employee->fresh()->is_active);
    }

    public function test_employee_can_only_see_their_own_profile(): void
    {
        $employee = $this->employee('Pegawai Sendiri', 'EMP-SELF');
        $this->employee('Pegawai Rahasia', 'EMP-OTHER');

        $this->actingAs($employee)
            ->get(route('employee.profile.show'))
            ->assertOk()
            ->assertSee('Pegawai Sendiri')
            ->assertSee('EMP-SELF')
            ->assertDontSee('Pegawai Rahasia')
            ->assertDontSee('EMP-OTHER');
    }

    public function test_employee_cannot_open_employee_management_pages(): void
    {
        $employee = User::factory()->create();

        $this->actingAs($employee)->get(route('admin.employees.index'))->assertForbidden();
        $this->actingAs($employee)->get(route('admin.employees.create'))->assertForbidden();
    }

    public function test_employee_cannot_change_role_or_department_from_profile_form(): void
    {
        $employee = $this->employee('Pegawai Aman', 'EMP-SAFE');
        $originalDepartmentId = $employee->employeeProfile->department_id;

        $this->actingAs($employee)->put(route('employee.profile.update'), [
            'email' => $employee->email,
            'phone' => '08123456789',
            'address' => 'Alamat baru',
            'role' => UserRole::Administrator->value,
            'department_id' => null,
            'position' => 'Direktur',
            'is_active' => false,
        ])->assertRedirect(route('employee.profile.show'));

        $this->assertSame(UserRole::Employee->value, $employee->fresh()->role);
        $this->assertTrue($employee->fresh()->is_active);
        $this->assertSame($originalDepartmentId, $employee->employeeProfile->fresh()->department_id);
        $this->assertSame('08123456789', $employee->employeeProfile->fresh()->phone);
    }

    public function test_employee_can_change_their_own_password(): void
    {
        $employee = User::factory()->create(['password' => 'OldPass123']);

        $this->actingAs($employee)->put(route('employee.profile.update'), [
            'email' => $employee->email,
            'current_password' => 'OldPass123',
            'password' => 'NewSecurePass123',
            'password_confirmation' => 'NewSecurePass123',
        ])->assertRedirect(route('employee.profile.show'));

        $this->assertTrue(Hash::check('NewSecurePass123', $employee->fresh()->password));
    }

    public function test_employee_profile_update_without_email_preserves_existing_email(): void
    {
        $employee = User::factory()->create(['email' => 'pegawai@example.test']);

        $this->actingAs($employee)->put(route('employee.profile.update'), [
            'phone' => '08123456789',
        ])->assertRedirect(route('employee.profile.show'));

        $this->assertSame('pegawai@example.test', $employee->fresh()->email);
    }

    public function test_employee_profile_update_accepts_valid_email_and_rejects_invalid_email(): void
    {
        $employee = User::factory()->create(['email' => 'pegawai@example.test']);

        $this->actingAs($employee)->put(route('employee.profile.update'), [
            'email' => 'baru@example.test',
        ])->assertRedirect(route('employee.profile.show'));

        $this->assertSame('baru@example.test', $employee->fresh()->email);

        $this->actingAs($employee)->put(route('employee.profile.update'), [
            'email' => 'alamat-bukan-email',
        ])->assertSessionHasErrors('email');

        $this->assertSame('baru@example.test', $employee->fresh()->email);
    }

    public function test_employee_profile_password_change_uses_strong_policy_and_requires_current_password(): void
    {
        $employee = User::factory()->create(['password' => 'OldPass123']);

        $this->actingAs($employee)->put(route('employee.profile.update'), [
            'current_password' => 'OldPass123',
            'password' => 'Short123',
            'password_confirmation' => 'Short123',
        ])->assertSessionHasErrors('password');

        $this->assertTrue(Hash::check('OldPass123', $employee->fresh()->password));

        $this->actingAs($employee)->put(route('employee.profile.update'), [
            'current_password' => 'WrongOldPass123',
            'password' => 'NewSecurePass123',
            'password_confirmation' => 'NewSecurePass123',
        ])->assertSessionHasErrors('current_password');

        $this->actingAs($employee)->put(route('employee.profile.update'), [
            'current_password' => 'OldPass123',
            'password' => 'NewSecurePass123',
            'password_confirmation' => 'NewSecurePass123',
        ])->assertRedirect(route('employee.profile.show'));

        $this->assertTrue(Hash::check('NewSecurePass123', $employee->fresh()->password));
    }

    private function administrator(): User
    {
        return User::factory()->create([
            'role' => UserRole::Administrator->value,
            'is_active' => true,
        ]);
    }

    private function employee(string $name, string $employeeNumber): User
    {
        $employee = User::factory()->create([
            'name' => $name,
            'role' => UserRole::Employee->value,
        ]);
        $department = Department::query()->firstOrCreate(['name' => 'Operasional']);

        EmployeeProfile::query()->create([
            'user_id' => $employee->id,
            'employee_number' => $employeeNumber,
            'department_id' => $department->id,
            'position' => 'Staf',
            'employment_status' => 'tetap',
        ]);

        return $employee;
    }

    private function employeeData(): array
    {
        return [
            'employee_number' => 'EMP-100',
            'name' => 'Pegawai Baru',
            'email' => 'pegawai@example.test',
            'phone' => '08123456789',
            'gender' => 'perempuan',
            'address' => 'Jakarta',
            'department' => 'Operasional',
            'position' => 'Staf',
            'hire_date' => '2026-01-15',
            'employment_status' => 'tetap',
            'password' => 'InitialPass123',
            'password_confirmation' => 'InitialPass123',
        ];
    }
}
