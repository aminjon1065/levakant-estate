<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class CreateCrmUser extends Command
{
    protected $signature = 'crm:user {email} {--name=} {--role=manager}';

    protected $description = 'Создать пользователя CRM (например, первого руководителя на сервере)';

    public function handle(): int
    {
        $password = (string) $this->secret('Пароль');

        $data = [
            'email' => (string) $this->argument('email'),
            'name' => (string) ($this->option('name') ?: $this->argument('email')),
            'role' => (string) $this->option('role'),
            'password' => $password,
        ];

        $validator = Validator::make($data, [
            'email' => ['required', 'email', 'max:255', Rule::unique(User::class, 'email')],
            'name' => ['required', 'string', 'max:255'],
            'role' => ['required', Rule::enum(Role::class)],
            'password' => ['required', 'string', 'min:8'],
        ], [
            'email.email' => 'Некорректный адрес почты.',
            'email.unique' => 'Пользователь с такой почтой уже есть.',
            'role.enum' => 'Неизвестная роль. Допустимо: '.implode(', ', array_column(Role::cases(), 'value')).'.',
            'password.min' => 'Пароль должен быть не короче 8 символов.',
            'password.required' => 'Пароль не может быть пустым.',
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $user = new User(['name' => $data['name'], 'email' => $data['email'], 'password' => $password]);
        $user->role = Role::from($data['role']);
        $user->save();

        $this->info("Пользователь {$user->email} создан ({$user->role->label()}).");

        return self::SUCCESS;
    }
}
