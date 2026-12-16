<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Memastikan akun yang dibuat seeder maupun hasil import database
 * benar-benar bisa login setelah deploy:
 *
 * - password bcrypt (driver aplikasi) tetap diterima,
 * - password argon2id dari server lama diterima walau driver aktif bcrypt
 *   (dulu Hash::check melempar RuntimeException → login 500),
 * - ganti password dengan password lama ber-hash argon2id juga diterima.
 */
class LoginAfterDeployTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Tulis hash langsung ke database: cast `hashed` pada model menolak
     * (melempar RuntimeException) hash yang algoritmanya bukan driver aktif,
     * sedangkan data hasil import memang tersimpan apa adanya.
     */
    private function storeRawPassword(User $user, string $hash): void
    {
        DB::table('users')->where('id', $user->getKey())->update(['password' => $hash]);
        $user->refresh();
    }

    public function test_instalasi_baru_langsung_bisa_login_dan_membuka_dashboard(): void
    {
        // Meniru `php artisan migrate --seed` di server baru: seluruh
        // DatabaseSeeder (role, permission, akun admin) lalu login HTTP.
        $this->seed();

        $this->post('/admin/login', [
            'nid'      => (string) config('services.admin.nid'),
            'password' => (string) config('services.admin.password'),
        ])->assertRedirect(route('admin.dashboard'));

        $this->assertAuthenticated();

        // Middleware admin.access + permission:dashboard.view harus meloloskan
        // akun yang baru dibuat seeder (tidak memantul ke halaman login).
        $this->get(route('admin.dashboard'))->assertOk();
    }

    public function test_login_dengan_hash_bcrypt_tetap_berhasil(): void
    {
        $user = User::factory()->create(['email' => 'bcrypt@example.test']);
        $this->storeRawPassword($user, password_hash('RahasiaLama123', PASSWORD_BCRYPT));

        $this->post('/admin/login', [
            'nid'      => $user->nid,
            'password' => 'RahasiaLama123',
        ])->assertRedirect(route('admin.dashboard'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_login_dengan_hash_argon2id_hasil_import_berhasil(): void
    {
        if (! defined('PASSWORD_ARGON2ID')) {
            $this->markTestSkipped('Build PHP ini tidak mendukung PASSWORD_ARGON2ID.');
        }

        $user = User::factory()->create(['email' => 'argon@example.test']);
        $this->storeRawPassword($user, password_hash('RahasiaLama123', PASSWORD_ARGON2ID));

        $this->post('/admin/login', [
            'nid'      => $user->nid,
            'password' => 'RahasiaLama123',
        ])->assertRedirect(route('admin.dashboard'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_password_salah_tetap_ditolak(): void
    {
        $user = User::factory()->create(['email' => 'salah@example.test']);
        $this->storeRawPassword($user, password_hash('RahasiaLama123', PASSWORD_BCRYPT));

        $this->from('/admin/login')->post('/admin/login', [
            'nid'      => $user->nid,
            'password' => 'password-keliru',
        ])->assertRedirect('/admin/login')
            ->assertSessionHasErrors(['nid' => 'NID atau password salah.']);

        $this->assertGuest();
    }

    public function test_nid_tidak_terdaftar_memberi_pesan_dan_kolom_error_yang_sama(): void
    {
        $this->from('/admin/login')->post('/admin/login', [
            'nid'      => 'NID-TIDAK-TERDAFTAR-999',
            'password' => 'password-keliru',
        ])->assertRedirect('/admin/login')
            ->assertSessionHasErrors(['nid' => 'NID atau password salah.']);

        $this->assertGuest();
    }

    public function test_ganti_password_di_pengaturan_menerima_hash_argon2id(): void
    {
        if (! defined('PASSWORD_ARGON2ID')) {
            $this->markTestSkipped('Build PHP ini tidak mendukung PASSWORD_ARGON2ID.');
        }

        $user = User::factory()->create(['email' => 'argon-settings@example.test']);
        $this->storeRawPassword($user, password_hash('RahasiaLama123', PASSWORD_ARGON2ID));

        $this->actingAs($user)
            ->putJson(route('admin.settings.password'), [
                'current_password'      => 'RahasiaLama123',
                'password'              => 'SandiBaru123',
                'password_confirmation' => 'SandiBaru123',
            ])
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->assertTrue(Hash::check('SandiBaru123', $user->fresh()->password));
    }

    public function test_password_lama_argon2id_yang_salah_tetap_ditolak(): void
    {
        $user = User::factory()->create(['email' => 'argon-salah@example.test']);
        $this->storeRawPassword($user, password_hash('RahasiaLama123', PASSWORD_BCRYPT));

        $this->actingAs($user)
            ->putJson(route('admin.settings.password'), [
                'current_password'      => 'salah-total',
                'password'              => 'SandiBaru123',
                'password_confirmation' => 'SandiBaru123',
            ])
            ->assertStatus(422);

        $this->assertTrue(Hash::check('RahasiaLama123', $user->fresh()->password));
    }
}
