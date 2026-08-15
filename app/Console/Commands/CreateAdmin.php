<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

class CreateAdmin extends Command
{
    protected $signature = 'pomobo:create-admin {username} {--name=} {--email=}';

    protected $description = 'Create the first Pomobo administrator';

    public function handle(): int
    {
        $password = $this->secret(__('installer.errors.console_password'));

        $data = [
            'username' => mb_strtolower((string) $this->argument('username')),
            'display_name' => (string) ($this->option('name') ?: $this->argument('username')),
            'email' => $this->option('email') ?: null,
            'password' => $password,
        ];

        $validator = Validator::make($data, [
            'username' => ['required', 'alpha_dash:ascii', 'max:80', 'unique:users,username'],
            'display_name' => ['required', 'string', 'max:120'],
            'email' => ['nullable', 'email', 'unique:users,email'],
            'password' => ['required', Password::min(8)->letters()->numbers()],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        User::query()->create([
            ...$validator->validated(),
            'is_admin' => true,
            'is_active' => true,
        ]);

        $this->info('Administrator wurde erstellt.');

        return self::SUCCESS;
    }
}
