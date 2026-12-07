<?php

namespace App\Http\Requests\Auth;

use App\Models\User;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (! $this->has('identifier') && $this->has('email')) {
            $this->merge(['identifier' => $this->input('email')]);
        }
    }

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'identifier' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string'],
            'remember' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'identifier.required' => 'Kode pegawai atau email wajib diisi.',
            'identifier.max' => 'Kode pegawai atau email terlalu panjang.',
            'password.required' => 'Kata sandi wajib diisi.',
        ];
    }

    public function authenticate(): void
    {
        $this->ensureIsNotRateLimited();

        $identifier = trim($this->string('identifier')->toString());
        $password = $this->string('password')->toString();
        $administrator = User::query()
            ->where('email', $identifier)
            ->where('role', 'administrator')
            ->where('is_active', true)
            ->first();

        if ($administrator !== null) {
            $user = Hash::check($password, $administrator->password) ? $administrator : null;
        } else {
            $employee = User::query()
                ->where('role', 'pegawai')
                ->where('is_active', true)
                ->whereHas('employeeProfile', fn ($query) => $query->where('employee_number', $identifier))
                ->first();

            $user = $employee !== null && Hash::check($password, $employee->password) ? $employee : null;
        }

        if ($user === null) {
            RateLimiter::hit($this->throttleKey());

            throw ValidationException::withMessages([
                'identifier' => 'Kode pegawai/email atau kata sandi yang Anda masukkan tidak sesuai.',
            ]);
        }

        Auth::login($user, $this->boolean('remember'));
        RateLimiter::clear($this->throttleKey());
    }

    private function ensureIsNotRateLimited(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), 5)) {
            return;
        }

        event(new Lockout($this));

        throw ValidationException::withMessages([
            'identifier' => 'Terlalu banyak percobaan masuk. Silakan coba kembali dalam satu menit.',
        ]);
    }

    private function throttleKey(): string
    {
        return Str::transliterate(Str::lower($this->string('identifier')).'|'.$this->ip());
    }
}
