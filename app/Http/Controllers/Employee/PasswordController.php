<?php

namespace App\Http\Controllers\Employee;

use App\Http\Controllers\Controller;
use App\Models\EmployeeAccountAuditLog;
use App\Support\PasswordPolicy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class PasswordController extends Controller
{
    public function edit(): View
    {
        return view('employee.password.edit');
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', ...PasswordPolicy::rules()],
        ], [
            'current_password.required' => 'Password sementara wajib diisi.',
            'current_password.current_password' => 'Password saat ini tidak sesuai.',
            'password.required' => 'Password baru wajib diisi.',
            'password.confirmed' => 'Konfirmasi password baru tidak sama.',
        ]);
        $employee = $request->user();

        DB::transaction(function () use ($employee, $validated): void {
            $employee->update([
                'password' => $validated['password'],
                'must_change_password' => false,
            ]);

            EmployeeAccountAuditLog::query()->create([
                'user_id' => $employee->id,
                'administrator_user_id' => null,
                'action' => 'password_changed',
                'details' => ['source' => 'first_login_or_employee'],
            ]);
        });

        return redirect()->route('employee.dashboard')->with('status', 'Password berhasil diperbarui.');
    }
}
