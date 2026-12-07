<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\EmployeeAccountAuditLog;
use App\Models\User;
use App\Services\MonthlyAttendanceSummaryService;
use App\Support\PasswordPolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class EmployeeController extends Controller
{
    public function index(Request $request, MonthlyAttendanceSummaryService $summaries): View
    {
        $employees = User::query()
            ->where('role', UserRole::Employee->value)
            ->with(['employeeProfile.department'])
            ->withCount('monthlyAttendanceSummaries')
            ->when($request->filled('search'), function (Builder $query) use ($request): void {
                $search = $request->string('search')->trim()->toString();
                $query->where(function (Builder $query) use ($search): void {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhereHas('employeeProfile', fn (Builder $profile) => $profile->where('employee_number', 'like', "%{$search}%"));
                });
            })
            ->when($request->filled('department_id'), fn (Builder $query) => $query->whereHas(
                'employeeProfile', fn (Builder $profile) => $profile->where('department_id', $request->integer('department_id')),
            ))
            ->when($request->input('status') === 'active', fn (Builder $query) => $query->where('is_active', true))
            ->when($request->input('status') === 'pending', fn (Builder $query) => $query->where('is_active', false)->whereNull('activated_at'))
            ->when($request->input('status') === 'inactive', fn (Builder $query) => $query->where('is_active', false)->whereNotNull('activated_at'))
            ->latest('id')
            ->paginate(10)
            ->withQueryString();

        return view('admin.employees.index', [
            'employees' => $employees,
            'departments' => Department::query()->orderBy('name')->get(),
            'unmappedHistoricalIdentities' => $summaries->unmappedSourceIdentities(),
        ]);
    }

    public function create(): View
    {
        return view('admin.employees.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate($this->rules(), $this->messages());

        $employee = DB::transaction(function () use ($validated): User {
            $department = filled($validated['department'])
                ? Department::query()->firstOrCreate(['name' => trim($validated['department'])])
                : null;

            $employee = User::query()->create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => $validated['password'],
                'role' => UserRole::Employee->value,
                'is_active' => true,
                'activated_at' => now(),
            ]);

            $employee->employeeProfile()->create($this->profileData($validated, $department?->id));

            return $employee;
        });

        return redirect()->route('admin.employees.show', $employee)->with('status', 'Pegawai berhasil ditambahkan.');
    }

    public function show(User $employee, MonthlyAttendanceSummaryService $summaries): View
    {
        $this->ensureEmployee($employee);

        return view('admin.employees.show', [
            'employee' => $employee->load('employeeProfile.department'),
            'historicalSummaries' => $summaries->employeeHistory($employee, 120),
        ]);
    }

    public function edit(User $employee): View
    {
        $this->ensureEmployee($employee);

        return view('admin.employees.edit', [
            'employee' => $employee->load('employeeProfile.department'),
        ]);
    }

    public function update(Request $request, User $employee): RedirectResponse
    {
        $this->ensureEmployee($employee);

        $validated = $request->validate($this->rules($employee), $this->messages());

        DB::transaction(function () use ($validated, $employee): void {
            $department = filled($validated['department'])
                ? Department::query()->firstOrCreate(['name' => trim($validated['department'])])
                : null;
            $previousValues = [
                'name' => $employee->name,
                'email' => $employee->email,
                'employee_number' => $employee->employeeProfile?->employee_number,
                'branch' => $employee->employeeProfile?->branch,
                'department' => $employee->employeeProfile?->department?->name,
                'position' => $employee->employeeProfile?->position,
                'employment_status' => $employee->employeeProfile?->employment_status,
            ];
            $nextValues = [
                'name' => $validated['name'],
                'email' => array_key_exists('email', $validated) ? $validated['email'] : $previousValues['email'],
                'employee_number' => $validated['employee_number'],
                'branch' => $validated['branch'] ?? null,
                'department' => $department?->name,
                'position' => $validated['position'] ?? null,
                'employment_status' => $validated['employment_status'],
            ];
            $changedFields = array_keys(array_filter(
                $nextValues,
                fn (mixed $value, string $field): bool => $value !== $previousValues[$field],
                ARRAY_FILTER_USE_BOTH,
            ));

            $employee->update([
                'name' => $validated['name'],
                'email' => array_key_exists('email', $validated) ? $validated['email'] : $employee->email,
            ]);

            $employee->employeeProfile()->updateOrCreate(
                ['user_id' => $employee->id],
                $this->profileData($validated, $department?->id),
            );

            if ($changedFields !== []) {
                EmployeeAccountAuditLog::query()->create([
                    'user_id' => $employee->id,
                    'administrator_user_id' => auth()->id(),
                    'action' => in_array('employee_number', $changedFields, true)
                        ? 'employee_number_changed'
                        : 'administrative_profile_updated',
                    'details' => [
                        'changed_fields' => $changedFields,
                        'employee_number_from' => $previousValues['employee_number'],
                        'employee_number_to' => $nextValues['employee_number'],
                    ],
                ]);
            }
        });

        return redirect()->route('admin.employees.show', $employee)->with('status', 'Data pegawai berhasil diperbarui.');
    }

    public function updateStatus(User $employee): RedirectResponse
    {
        $this->ensureEmployee($employee);
        $isActive = ! $employee->is_active;
        DB::transaction(function () use ($employee, $isActive): void {
            $employee->update([
                'is_active' => $isActive,
                'activated_at' => $isActive ? ($employee->activated_at ?? now()) : $employee->activated_at,
            ]);
            EmployeeAccountAuditLog::query()->create([
                'user_id' => $employee->id,
                'administrator_user_id' => auth()->id(),
                'action' => $isActive ? 'account_activated' : 'account_deactivated',
                'details' => ['employee_number' => $employee->employeeProfile?->employee_number],
            ]);
        });

        $message = $employee->is_active ? 'Akun pegawai berhasil diaktifkan.' : 'Akun pegawai berhasil dinonaktifkan.';

        return redirect()->route('admin.employees.index')->with('status', $message);
    }

    private function rules(?User $employee = null): array
    {
        $employeeNumberRule = Rule::unique('employee_profiles', 'employee_number');

        if ($employee !== null) {
            $employeeNumberRule->ignore($employee->employeeProfile?->id);
        }

        return [
            'employee_number' => ['required', 'string', 'max:50', $employeeNumberRule],
            'name' => ['required', 'string', 'max:255'],
            'email' => [$employee ? 'sometimes' : 'required', 'required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($employee?->id)],
            'branch' => ['nullable', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:30'],
            'gender' => ['nullable', Rule::in(['laki-laki', 'perempuan'])],
            'address' => ['nullable', 'string', 'max:2000'],
            'department' => ['nullable', 'string', 'max:255'],
            'position' => ['nullable', 'string', 'max:255'],
            'hire_date' => ['nullable', 'date'],
            'employment_status' => ['required', Rule::in(['belum_terverifikasi', 'tetap', 'kontrak', 'magang', 'honorer'])],
            'password' => [$employee ? 'nullable' : 'required', ...PasswordPolicy::rules(), 'confirmed'],
        ];
    }

    private function profileData(array $validated, ?int $departmentId): array
    {
        return [
            'employee_number' => $validated['employee_number'],
            'branch' => $validated['branch'] ?? null,
            'phone' => $validated['phone'] ?? null,
            'gender' => $validated['gender'] ?? null,
            'address' => $validated['address'] ?? null,
            'department_id' => $departmentId,
            'position' => $validated['position'] ?? null,
            'hire_date' => $validated['hire_date'] ?? null,
            'employment_status' => $validated['employment_status'],
        ];
    }

    private function ensureEmployee(User $employee): void
    {
        abort_unless($employee->role === UserRole::Employee->value, 404);
    }

    private function messages(): array
    {
        return [
            'employee_number.required' => 'Kode pegawai wajib diisi.',
            'employee_number.unique' => 'Kode pegawai sudah digunakan.',
            'name.required' => 'Nama lengkap wajib diisi.',
            'email.email' => 'Masukkan alamat email yang valid.',
            'email.unique' => 'Email sudah terdaftar.',
            'employment_status.required' => 'Status kepegawaian wajib dipilih.',
            'password.required' => 'Kata sandi awal wajib diisi.',
            'password.min' => 'Kata sandi minimal 12 karakter.',
            'password.confirmed' => 'Konfirmasi kata sandi tidak sama.',
        ];
    }
}
