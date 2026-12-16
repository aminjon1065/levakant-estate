<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Seeder;

class DemoUsersSeeder extends Seeder
{
    public function run(): void
    {
        // Известные пароли — только для локальной разработки.
        if (! app()->environment('local')) {
            return;
        }

        foreach ([
            ['director@retan.test', 'Руководитель', Role::Director],
            ['manager@retan.test', 'Менеджер', Role::Manager],
            ['admin@retan.test', 'Администратор', Role::Admin],
        ] as [$email, $name, $role]) {
            $user = User::firstOrNew(['email' => $email]);
            $user->name = $name;
            $user->password = 'password';
            $user->role = $role;
            $user->save();
        }
    }
}
