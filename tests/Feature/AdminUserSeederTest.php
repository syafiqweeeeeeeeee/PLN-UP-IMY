<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\AdminUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\TestCase;

class AdminUserSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_creates_admin_user_with_super_admin_role(): void
    {
        // REVISI AKTOR — role admin kini "Super Admin" (role legacy
        // "Administrator" dihapus dari database).
        $role = Role::firstOrCreate(['name' => 'Super Admin'], ['status' => true]);

        $this->seed(AdminUserSeeder::class);

        $admin = User::where('email', 'admin@example.com')->first();

        $this->assertNotNull($admin);
        $this->assertSame('Super Admin', $admin->role);
        $this->assertSame($role->id, $admin->role_id);
        $this->assertTrue(Hash::check('password123', $admin->password));

        // Pivot role_user wajib ada — sumber permission @can & middleware
        $this->assertTrue(
            $admin->roles()->where('roles.id', $role->id)->exists()
        );
    }

    public function test_creates_role_and_permissions_when_missing(): void
    {
        // DB kosong total — seeder harus memanggil PermissionSeeder sendiri
        $this->seed(AdminUserSeeder::class);

        $role = Role::where('name', 'Super Admin')->first();
        $this->assertNotNull($role);
        $this->assertGreaterThan(0, $role->permissions()->count());

        $admin = User::where('email', 'admin@example.com')->first();
        $this->assertNotNull($admin);

        // Akun langsung punya akses penuh
        $this->assertTrue($admin->hasPermission('dashboard.view'));
        $this->assertTrue($admin->hasPermission('users.delete'));
    }

    public function test_is_idempotent_no_duplicate_admin(): void
    {
        $this->seed(AdminUserSeeder::class);
        $this->seed(AdminUserSeeder::class);

        $this->assertSame(
            1,
            User::where('email', 'admin@example.com')->count()
        );
    }

    public function test_tidak_menimpa_password_akun_yang_sudah_ada(): void
    {
        // Skenario server yang database-nya hasil import / password admin
        // sudah diganti: `db:seed` ulang tidak boleh mengembalikan password
        // ke ADMIN_PASSWORD di .env.
        $this->seed(AdminUserSeeder::class);

        $admin = User::where('email', 'admin@example.com')->firstOrFail();
        $admin->forceFill(['password' => 'PasswordBaruAdmin1'])->save();

        config(['services.admin.password' => 'PasswordLainDiEnv1']);

        $this->seed(AdminUserSeeder::class);

        $admin->refresh();

        $this->assertTrue(Hash::check('PasswordBaruAdmin1', $admin->password));
        $this->assertFalse(Hash::check('PasswordLainDiEnv1', $admin->password));
    }

    public function test_gagal_jelas_bila_password_kosong_saat_membuat_akun(): void
    {
        // Dulu akun tersimpan dengan hash kosong sehingga tidak bisa login
        // sama sekali. Sekarang seeder berhenti dengan pesan jelas.
        config(['services.admin.password' => '']);

        $this->expectException(RuntimeException::class);

        $this->seed(AdminUserSeeder::class);
    }

    public function test_tidak_membuat_akun_contoh_di_production(): void
    {
        // Server produksi hanya boleh punya akun yang dibuat sungguhan,
        // bukan Admin Bidang contoh berpassword sama dengan admin.
        // Seeder dipanggil langsung (bukan lewat `db:seed`) agar tidak
        // memicu konfirmasi interaktif command di environment production.
        $this->app['env'] = 'production';

        (new AdminUserSeeder())->run();

        $this->assertNotNull(User::where('email', 'admin@example.com')->first());
        $this->assertNull(User::where('email', 'admin.operasi@example.com')->first());
        $this->assertNull(User::where('email', 'admin.pemeliharaan@example.com')->first());
    }

    public function test_admin_baru_langsung_bisa_login(): void
    {
        $this->seed(AdminUserSeeder::class);

        $admin = User::where('email', 'admin@example.com')->firstOrFail();

        $this->assertTrue($admin->passwordMatches('password123'));
        $this->assertFalse($admin->must_change_password);
        $this->assertSame('admin.dashboard', $admin->dashboardRouteName());
    }
}
