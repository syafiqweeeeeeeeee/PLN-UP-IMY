<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Modul Hari Libur, Pengguna, Link Kerja, dan Data Karyawan dari Portal
 * Karyawan (role Security / pengguna ber-dashboard karyawan).
 *
 * URL & tampilan diselaraskan dengan modul portal lain (/karyawan/berita,
 * /karyawan/pengumuman, /karyawan/galeri, /karyawan/data-tamu): memakai
 * layout Portal Karyawan (topbar portal, bukan sidebar admin).
 */
class KaryawanPortalModulTest extends TestCase
{
    use RefreshDatabase;

    private function securityWithAllPermissions(): User
    {
        $this->seed(\Database\Seeders\PermissionSeeder::class);

        $security = Role::where('name', User::SECURITY_ROLE)->firstOrFail();
        $security->update(['dashboard' => Role::DASHBOARD_KARYAWAN]);
        $security->permissions()->sync(Permission::pluck('id')->all());

        $user = User::factory()->create(['role' => User::SECURITY_ROLE]);
        $user->role_id = $security->id;
        $user->save();
        $user->roles()->sync([$security->id]);

        return $user;
    }

    public function test_portal_dropdown_links_use_karyawan_urls(): void
    {
        $user = $this->securityWithAllPermissions();

        $response = $this->actingAs($user)->get(route('karyawan.dashboard'));

        $response->assertOk()
            ->assertSee(route('karyawan.hari-libur.index'), false)
            ->assertSee(route('karyawan.users.index'), false)
            ->assertSee(route('karyawan.work-links.index'), false)
            ->assertSee(route('karyawan.karyawan_data.index'), false);

        $this->assertSame('/karyawan/hari-libur', parse_url(route('karyawan.hari-libur.index'), PHP_URL_PATH));
        $this->assertSame('/karyawan/pengguna', parse_url(route('karyawan.users.index'), PHP_URL_PATH));
        $this->assertSame('/karyawan/pengguna/create', parse_url(route('karyawan.users.create'), PHP_URL_PATH));
        $this->assertSame('/karyawan/link-kerja', parse_url(route('karyawan.work-links.index'), PHP_URL_PATH));
        $this->assertSame('/karyawan/link-kerja/create', parse_url(route('karyawan.work-links.create'), PHP_URL_PATH));
        $this->assertSame('/karyawan/data-karyawan', parse_url(route('karyawan.karyawan_data.index'), PHP_URL_PATH));
        $this->assertSame('/karyawan/data-karyawan/create', parse_url(route('karyawan.karyawan_data.create'), PHP_URL_PATH));
    }

    public function test_security_can_open_all_four_modules_in_portal_layout(): void
    {
        $user = $this->securityWithAllPermissions();

        foreach ([
            'karyawan.hari-libur.index',
            'karyawan.users.index',
            'karyawan.users.create',
            'karyawan.work-links.index',
            'karyawan.work-links.create',
            'karyawan.karyawan_data.index',
            'karyawan.karyawan_data.create',
        ] as $routeName) {
            $this->actingAs($user)->get(route($routeName))
                ->assertOk()
                ->assertSee('kry-topbar', false)
                ->assertSee('Portal Security');
        }
    }

    public function test_security_does_not_see_or_open_kunjungan_tamu(): void
    {
        $user = $this->securityWithAllPermissions();

        $this->actingAs($user)->get(route('karyawan.dashboard'))
            ->assertOk()
            ->assertDontSee('Kunjungan Tamu')
            ->assertDontSee(route('karyawan.kunjungan-tamu'), false);

        $this->actingAs($user)->get(route('karyawan.kunjungan-tamu'))
            ->assertForbidden();
    }

    public function test_admin_modules_still_render_with_admin_layout(): void
    {
        $user = $this->securityWithAllPermissions();

        $this->actingAs($user)->get(route('admin.hari-libur.index'))
            ->assertOk()
            ->assertDontSee('kry-topbar', false);
    }
}
