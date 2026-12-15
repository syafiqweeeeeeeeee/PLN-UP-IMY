<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

/**
 * Membuat akun Super Admin agar fresh install selalu punya
 * akun login ke dashboard admin.
 *
 * - Idempotent: aman dijalankan berulang.
 * - REVISI AKTOR: memakai role "Super Admin" (bukan legacy
 *   "Administrator" yang sudah dihapus dari database).
 * - Role Super Admin dibuat bila belum ada (mis. seeder ini
 *   dipanggil langsung via db:seed --class sebelum PermissionSeeder),
 *   lengkap dengan seluruh permission yang terdaftar.
 * - Email & password dapat dioverride lewat .env:
 *   ADMIN_EMAIL / ADMIN_PASSWORD (wajib diganti di produksi).
 *
 * PENTING untuk server yang memakai database import:
 * - Password akun yang SUDAH ADA tidak pernah ditimpa. Kalau ditimpa,
 *   password akun hasil import (dan password yang sudah diganti admin)
 *   akan kembali ke nilai ADMIN_PASSWORD setiap `db:seed` dijalankan.
 * - ADMIN_PASSWORD kosong saat akun harus dibuat akan menghentikan seeder
 *   dengan pesan jelas — dulu akun jadi tersimpan dengan hash password
 *   kosong sehingga tidak bisa login sama sekali.
 * - Di APP_ENV=production akun contoh Admin Bidang tidak dibuat (installer
 *   hanya membuat akun Administrator), agar server baru tidak punya akun
 *   contoh berpassword yang dikenal.
 */
class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        // PermissionSeeder selalu dijalankan (idempotent — firstOrCreate):
        // selain membuat role Super Admin/Admin Bidang/Karyawan bila belum
        // ada, ia juga memastikan seluruh permission terdaftar lalu
        // tersinkron ke role — akun langsung punya akses penuh.
        $this->call(PermissionSeeder::class);

        $superAdmin = Role::where('name', User::SUPER_ADMIN_ROLE)->firstOrFail();

        $nid      = (string) config('services.admin.nid', 'ADMIN');
        $email    = (string) config('services.admin.email', 'admin@example.com');
        $password = (string) config('services.admin.password', '');

        $admin = User::firstOrNew(['email' => $email]);

        if (! $admin->exists) {
            if (trim($password) === '') {
                throw new RuntimeException(
                    'ADMIN_PASSWORD kosong di .env. Isi dulu (mis. ADMIN_PASSWORD="..." di .env) '
                    .'agar akun admin yang dibuat bisa dipakai login, lalu jalankan ulang seeder.'
                );
            }

            $admin->password = Hash::make($password);
        }

        if (! $admin->exists) {
            $admin->name    = 'Super Admin';
            $admin->nid     = $nid;
            $admin->role    = $superAdmin->name;
            $admin->role_id = $superAdmin->id;
        } elseif (trim((string) $admin->nid) === '') {
            // Akun admin lama tanpa NID → isi dari ADMIN_NID agar bisa login.
            $admin->nid = $nid;
        }

        $admin->save();

        // Sistem permission (@can, middleware permission:) membaca dari
        // pivot role_user. Hanya diisi untuk akun baru atau akun yang belum
        // punya role sama sekali — jangan mengubah role akun hasil import.
        if ($admin->roles()->count() === 0) {
            $admin->roles()->syncWithoutDetaching([$superAdmin->id]);
        }

        $this->seedDepartmentAdmins($password);
    }

    /**
     * RBAC — contoh akun Admin Bidang (delegasi per bidang).
     * Akun terikat satu bidang via users.department_id; hanya bisa
     * mengelola Pengumuman Internal & Link Kerja bidangnya.
     */
    private function seedDepartmentAdmins(string $password): void
    {
        // Di server produksi jangan pernah membuat akun contoh dengan
        // password yang dikenal (ADMIN_PASSWORD). Admin sungguhan dibuat
        // lewat panel Pengguna. Dev/testing tetap mendapat akun contoh.
        if (app()->environment('production')) {
            $this->command?->warn('Production: akun contoh Admin Bidang dilewati.');

            return;
        }

        $role = Role::where('name', User::DEPARTMENT_ADMIN_ROLE)->first();

        if (! $role) {
            return; // PermissionSeeder belum jalan → lewati.
        }

        $samples = [
            ['name' => 'Admin Operasi',      'nid' => 'ADM-OPS', 'email' => 'admin.operasi@example.com',      'department' => 'operasi'],
            ['name' => 'Admin Pemeliharaan', 'nid' => 'ADM-PEM', 'email' => 'admin.pemeliharaan@example.com', 'department' => 'pemeliharaan'],
            ['name' => 'Admin SDM',          'nid' => 'ADM-SDM', 'email' => 'admin.sdm@example.com',          'department' => 'business_support'],
        ];

        foreach ($samples as $sample) {
            $departmentId = \App\Models\Department::byCode($sample['department'])?->id;

            $deptAdmin = User::firstOrNew(['email' => $sample['email']]);

            if (! $deptAdmin->exists) {
                // Tanpa password yang layak, jangan buat akun contoh yang
                // tidak bisa dipakai login.
                if (trim($password) === '') {
                    $this->command?->warn('ADMIN_PASSWORD kosong — akun contoh Admin Bidang dilewati.');

                    return;
                }

                $deptAdmin->password      = Hash::make($password);
                $deptAdmin->name          = $sample['name'];
                $deptAdmin->nid           = $sample['nid'];
                $deptAdmin->role          = $role->name;
                $deptAdmin->role_id       = $role->id;
                $deptAdmin->department    = $sample['department'];
                $deptAdmin->department_id = $departmentId;
                $deptAdmin->save();
            }

            if ($deptAdmin->roles()->count() === 0) {
                $deptAdmin->roles()->syncWithoutDetaching([$role->id]);
            }
        }
    }
}
