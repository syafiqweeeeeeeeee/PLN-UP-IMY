<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Membuat akun Karyawan contoh agar portal karyawan langsung bisa
 * dicoba setelah fresh install / re-seed.
 *
 * - Idempotent: aman dijalankan berulang.
 * - Role "Karyawan" dibuat bila belum ada (fallback jika seeder ini
 *   dipanggil langsung tanpa PermissionSeeder).
 * - Password akun yang SUDAH ADA tidak ditimpa, supaya akun hasil
 *   import database (atau akun yang passwordnya sudah diganti) tetap
 *   bisa login setelah `db:seed` dijalankan ulang.
 */
class KaryawanUserSeeder extends Seeder
{
    public function run(): void
    {
        $karyawan = Role::where('name', 'Karyawan')->first();

        if (! $karyawan) {
            $this->call(PermissionSeeder::class);
            $karyawan = Role::where('name', 'Karyawan')->firstOrFail();
        }

        $user = User::firstOrNew(['email' => 'opaladzmii@gmail.com']);

        if (! $user->exists) {
            $user->name     = 'Naufal Adzmi';
            $user->nid      = 'KRY-001';
            $user->password = Hash::make('karyawan123');
            $user->role     = $karyawan->name;
            $user->role_id  = $karyawan->id;
            $user->save();
        }

        // Pivot role_user — dibaca oleh @can & middleware role check.
        // Hanya diisi bila akun belum punya role sama sekali.
        if ($user->roles()->count() === 0) {
            $user->roles()->syncWithoutDetaching([$karyawan->id]);
        }
    }
}
