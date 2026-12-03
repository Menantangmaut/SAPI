<?php

namespace App\Http\Controllers\Employee;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function show(Request $request): View
    {
        return view('employee.profile.show', [
            'employee' => $request->user()->load('employeeProfile.department'),
        ]);
    }

    public function edit(Request $request): View
    {
        return view('employee.profile.edit', [
            'employee' => $request->user()->load('employeeProfile.department'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'phone' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:2000'],
            'current_password' => ['nullable', 'required_with:password', 'current_password'],
            'password' => ['nullable', 'string', 'min:8', 'confirmed'],
        ], [
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Masukkan alamat email yang valid.',
            'email.unique' => 'Email sudah digunakan akun lain.',
            'current_password.required_with' => 'Kata sandi saat ini wajib diisi untuk mengubah kata sandi.',
            'current_password.current_password' => 'Kata sandi saat ini tidak sesuai.',
            'password.min' => 'Kata sandi baru minimal 8 karakter.',
            'password.confirmed' => 'Konfirmasi kata sandi baru tidak sama.',
        ]);

        DB::transaction(function () use ($validated, $user): void {
            $user->update(['email' => $validated['email']]);
            $user->employeeProfile()->updateOrCreate(
                ['user_id' => $user->id],
                ['phone' => $validated['phone'] ?? null, 'address' => $validated['address'] ?? null],
            );

            if (filled($validated['password'] ?? null)) {
                $user->update(['password' => $validated['password']]);
            }
        });

        return redirect()->route('employee.profile.show')->with('status', 'Profil berhasil diperbarui.');
    }
}
