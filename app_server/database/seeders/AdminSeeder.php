<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class AdminSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $email = config('auth.first_admin.email');
        $password = config('auth.first_admin.password');

        if (!$password) {
            $password = Str::password(20);
            $this->command?->warn("ADMIN_PASSWORD is not set. First admin: $email / $password");
        }

        $admin = User::create([
            'name' => 'admin',
            'email' => $email,
            'password' => Hash::make($password),
        ]);
        $admin->assignRole('admin');
    }
}
