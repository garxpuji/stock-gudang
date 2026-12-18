<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use RuntimeException;

class UserSeeder extends Seeder
{
    public function run(#[\SensitiveParameter] ?string $initialPassword = null): void
    {
        $superadmin = [
            'email' => 'tegar@gayuhmedia.id',
            'name' => 'Tegar Pratama (Principal NOC)',
            'role' => 'superadmin',
            'phone' => '081298765432',
        ];

        if (! app()->runningUnitTests()) {
            if (User::exists()) {
                return;
            }

            $password = $initialPassword ?? env('INITIAL_ADMIN_PASSWORD') ?? $this->command?->secret('Kata sandi awal Superadmin', false);
            if (validator(['password' => $password], [
                'password' => ['bail', 'required', 'string', Password::defaults()],
            ])->fails()) {
                throw new RuntimeException('Kata sandi awal harus memuat huruf dan angka, minimal 10 karakter dan maksimal 72 byte untuk bcrypt.');
            }

            User::create($superadmin + ['password' => Hash::make($password), 'is_active' => true]);

            return;
        }

        // Akun berikut hanya untuk pengujian otomatis.
        $accounts = [
            [
                'email' => 'admin@gayuhmedia.id',
                'name' => 'Budi Santoso',
                'role' => 'admin_gudang',
                'phone' => '081234567890',
            ],
            $superadmin,
            [
                'email' => 'gudang@gayuhmedia.id',
                'name' => 'Aris Munandar',
                'role' => 'admin_gudang',
                'phone' => '081377889900',
            ],
        ];

        foreach ($accounts as $account) {
            User::firstOrCreate(
                ['email' => $account['email']],
                [
                    'name' => $account['name'],
                    'role' => $account['role'],
                    'phone' => $account['phone'],
                    'password' => Hash::make('password'),
                    'is_active' => true,
                ]
            );
        }
    }
}
