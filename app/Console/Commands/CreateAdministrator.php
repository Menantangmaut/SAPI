<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\User;
use App\Support\PasswordPolicy;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;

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
            'password' => ['required', ...PasswordPolicy::rules()],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->components->error($error);
            }

            return self::FAILURE;
        }

        $administrator = DB::transaction(fn (): User => User::query()->create([
            'name' => $name,
            'email' => $email,
            'password' => Hash::make($password),
            'role' => UserRole::Administrator->value,
            'is_active' => true,
        ]));

        Log::notice('Administrator account created via sapi:make-admin.', [
            'administrator_user_id' => $administrator->id,
        ]);

        $this->components->info('Akun administrator berhasil dibuat.');

        return self::SUCCESS;
    }
}
