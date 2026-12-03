<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class CreateAdministrator extends Command
{
    protected $signature = 'sapi:make-admin';

    protected $description = 'Create an administrator account securely';

    public function handle(): int
    {
        $name = $this->ask('Nama administrator');
        $email = $this->ask('Alamat email');
        $password = $this->secret('Kata sandi (minimal 12 karakter)');
        $validator = validator(compact('name', 'email', 'password'), [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', Password::min(12)->mixedCase()->numbers()],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->components->error($error);
            }

            return self::FAILURE;
        }

        $administrator = User::query()->create([
            'name' => $name,
            'email' => $email,
            'password' => Hash::make($password),
        ]);
        $administrator->forceFill(['role' => UserRole::Administrator->value])->save();

        $this->components->info('Akun administrator berhasil dibuat.');

        return self::SUCCESS;
    }
}
