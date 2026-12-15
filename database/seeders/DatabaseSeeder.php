<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     *
     * Di production hanya data yang benar-benar dibutuhkan server: role &
     * permission, akun admin, master menu, serta master bidang/jabatan.
     * Akun & link contoh (KaryawanUserSeeder, WorkLinkSeeder, test@example.com)
     * hanya dibuat di luar production agar server baru tidak punya akun
     * berpassword dikenal.
     */
    public function run(): void
    {
        $this->call([
            PermissionSeeder::class,
            AdminUserSeeder::class,
            MasterMenuSeeder::class,
            // Master Bidang lebih dulu — WorkLinkSeeder memetakan setiap
            // link khusus ke baris bidangs (bidang_id).
            MasterBidangJabatanSeeder::class,
        ]);

        if (app()->environment('production')) {
            $this->command?->warn('Production: akun & link contoh tidak dibuat.');

            return;
        }

        $this->call([
            KaryawanUserSeeder::class,
            WorkLinkSeeder::class,
        ]);

        // firstOrCreate agar seeder aman dijalankan berulang (tidak error duplicate)
        User::firstOrCreate(
            ['email' => 'test@example.com'],
            ['name' => 'Test User', 'nid' => 'TEST001', 'password' => 'password123']
        );
    }
}
