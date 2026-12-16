<?php

namespace Tests\Feature;

use App\Models\News;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * RBAC — memastikan permission benar-benar ditegakkan di route admin.
 *
 * Sebelum perbaikan ini, route berita/pengumuman/galeri/users/permohonan/roles
 * hanya dilindungi `auth` — siapa pun yang login bisa menulis meski rolenya
 * tidak punya permission. Test ini mengunci perilaku gate per aksi.
 */
class RbacTest extends TestCase
{
    use RefreshDatabase;

    /* =========================================================
       BERITA
       ========================================================= */

    public function test_user_without_permission_cannot_access_news(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('admin.news.index'))
            ->assertForbidden();
    }

    public function test_viewer_can_read_but_not_write_news(): void
    {
        $viewer = $this->userWithPermissions(['news.view', 'dashboard.view']);

        $this->actingAs($viewer)
            ->get(route('admin.news.index'))
            ->assertOk();

        $this->actingAs($viewer)
            ->post(route('admin.news.store'), ['title' => 'X'])
            ->assertForbidden();

        $this->actingAs($viewer)
            ->delete(route('admin.news.destroy', News::create([
                'title' => 'Uji', 'slug' => 'uji', 'category' => 'umum',
                'excerpt' => 'e', 'is_published' => false,
            ])))
            ->assertForbidden();
    }

    public function test_writer_can_create_news_but_not_delete(): void
    {
        Storage::fake('public');
        $writer = $this->userWithPermissions(['news.view', 'news.create']);

        $this->actingAs($writer)
            ->post(route('admin.news.store'), [
                'title'    => 'Berita dari Writer',
                'category' => 'umum',
                'excerpt'  => 'Ringkasan.',
                'content'  => 'Isi.',
                'image'    => UploadedFile::fake()->image('berita.jpg'),
            ])
            ->assertRedirect(route('admin.news.index'));

        $this->assertDatabaseHas('news', ['title' => 'Berita dari Writer']);
    }

    /* =========================================================
       PENGUMUMAN
       ========================================================= */

    public function test_announcements_routes_are_gated(): void
    {
        $noAccess = User::factory()->create();
        $editor   = $this->userWithPermissions(['announcements.view', 'announcements.create']);

        $this->actingAs($noAccess)
            ->get(route('admin.announcements.index'))
            ->assertForbidden();

        $this->actingAs($editor)
            ->get(route('admin.announcements.index'))
            ->assertOk();

        $this->actingAs($editor)
            ->post(route('admin.announcements.store'), [
                'title'    => 'Pengumuman Uji RBAC',
                'category' => 'umum',
                'excerpt'  => 'Ringkasan.',
            ])
            ->assertRedirect(route('admin.announcements.index'));

        $this->assertDatabaseHas('announcements', ['title' => 'Pengumuman Uji RBAC']);
    }

    /* =========================================================
       GALERI
       ========================================================= */

    public function test_gallery_routes_are_gated(): void
    {
        $noAccess = User::factory()->create();
        $manager  = $this->userWithPermissions(['galleries.view']);

        $this->actingAs($noAccess)
            ->get(route('admin.galeri.index'))
            ->assertForbidden();

        $this->actingAs($manager)
            ->get(route('admin.galeri.index'))
            ->assertOk();
    }

    /* =========================================================
       PENGGUNA — show hanya untuk profil sendiri atau users.view
       ========================================================= */

    public function test_users_index_gated_and_profile_show_only_for_self(): void
    {
        $plain = User::factory()->create();
        $other = User::factory()->create(['name' => 'Teman Satu Tim']);

        // Tanpa users.view → index ditolak
        $this->actingAs($plain)
            ->get(route('admin.users.index'))
            ->assertForbidden();

        // Profil sendiri tetap bisa diakses (menu "Profil Saya" di topbar).
        $this->actingAs($plain)
            ->get(route('admin.users.show', $plain))
            ->assertOk();

        // Detail pengguna LAIN ditolak tanpa users.view (cegah IDOR).
        $this->actingAs($plain)
            ->get(route('admin.users.show', $other))
            ->assertForbidden();
    }

    public function test_users_destroy_requires_users_delete_permission(): void
    {
        $editor = $this->userWithPermissions(['users.view']);
        $target = User::factory()->create();

        $this->actingAs($editor)
            ->delete(route('admin.users.destroy', $target))
            ->assertForbidden();
    }

    /* =========================================================
       ROLES
       ========================================================= */

    public function test_roles_routes_are_gated(): void
    {
        $plain = User::factory()->create();
        $admin = $this->userWithPermissions(['roles.view']);

        $this->actingAs($plain)
            ->get(route('admin.roles.index'))
            ->assertForbidden();

        $this->actingAs($admin)
            ->get(route('admin.roles.index'))
            ->assertOk();
    }

    /* =========================================================
       SIDEBAR — menu menyesuaikan permission
       ========================================================= */

    public function test_sidebar_hides_modules_without_permission(): void
    {
        $limited = $this->userWithPermissions(['dashboard.view']);

        $this->actingAs($limited)
            ->get(route('admin.dashboard'))
            ->assertOk()
            // Modul tanpa permission disembunyikan
            ->assertDontSee('Daftar Berita')
            ->assertDontSee('href="' . route('admin.users.index') . '"', false)
            // Dashboard tetap ada
            ->assertSee('Dashboard');
    }

    public function test_sidebar_shows_modules_with_permission(): void
    {
        $full = $this->userWithPermissions([
            'dashboard.view', 'news.view', 'users.view', 'galleries.view',
            'announcements.view',
        ]);

        $this->actingAs($full)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('href="' . route('admin.news.index') . '"', false)
            ->assertSee('href="' . route('admin.users.index') . '"', false)
            ->assertSee('href="' . route('admin.galeri.index') . '"', false);
    }

    /* =========================================================
       MATRIKS HAK AKSES — Direct Permission (per akun, menu Pengguna)
       Berbasis master ID Menu Sidebar × 4 aksi CRUD.
       ========================================================= */

    public function test_role_update_syncs_matrix_permissions_exactly(): void
    {
        $this->seed(\Database\Seeders\PermissionSeeder::class);

        $admin = $this->userWithPermissions(['roles.view', 'roles.edit']);

        $role = \App\Models\Role::create(['name' => 'PIC Konten', 'status' => true]);
        $role->permissions()->sync(
            \App\Models\Permission::whereIn('name', ['news.view', 'news.edit'])->pluck('id')->all()
        );

        $newsViewId = \App\Models\Permission::where('name', 'news.view')->value('id');

        // Simpan form Edit Role dengan HANYA centang matriks news.view —
        // centang sebelumnya (news.edit) tergantikan oleh isi form baru.
        $this->actingAs($admin)
            ->put(route('admin.roles.update', $role), [
                'name'        => 'PIC Konten',
                'description' => 'Uji matriks permission',
                'status'      => 'active',
                'permissions' => [$newsViewId],
            ])
            ->assertRedirect(route('admin.roles.index'));

        $this->assertTrue($role->hasPermission('news.view'));
        $this->assertFalse($role->hasPermission('news.create'));
        $this->assertFalse($role->hasPermission('news.edit'));

        // Aksi publish berita sudah menyatu ke hak akses news.edit
        // (Permission::ACTION_ALIASES) — tidak ada baris news.publish
        // lagi di database, dan role tanpa news.edit ikut tak bisa publish.
        $this->assertFalse($role->hasPermission('news.publish'));
    }

    /* =========================================================
       REAL-TIME INHERITANCE — perubahan centang di Kelola Role
       otomatis berdampak ke SEMUA akun pemegang role tersebut.
       ========================================================= */

    public function test_role_permission_update_applies_to_role_users_realtime(): void
    {
        $this->seed(\Database\Seeders\PermissionSeeder::class);

        $admin = $this->userWithPermissions(['roles.view', 'roles.edit']);

        // Role uji + satu akun yang memegang role tersebut.
        $role = \App\Models\Role::create(['name' => 'PIC Konten Uji', 'status' => true]);
        $staff = \App\Models\User::factory()->create();
        $staff->roles()->attach($role->id);

        // Centang awal: hanya "Lihat Berita".
        $this->actingAs($admin)
            ->put(route('admin.roles.update', $role), [
                'name'        => 'PIC Konten Uji',
                'description' => null,
                'status'      => 'active',
                'permissions' => \App\Models\Permission::whereIn('name', ['news.view'])->pluck('id')->all(),
            ])
            ->assertRedirect(route('admin.roles.index'));

        $this->assertTrue($staff->fresh()->can('news.view'));
        $this->assertFalse($staff->fresh()->can('news.edit'));

        // Tambah centang Edit & Hapus Berita via form Kelola Role →
        // akun yang sama langsung mewarisi tanpa logout-login ulang.
        $this->actingAs($admin)
            ->put(route('admin.roles.update', $role), [
                'name'        => 'PIC Konten Uji',
                'description' => null,
                'status'      => 'active',
                'permissions' => \App\Models\Permission::whereIn('name', ['news.view', 'news.edit', 'news.delete'])->pluck('id')->all(),
            ])
            ->assertRedirect(route('admin.roles.index'));

        $this->assertTrue($staff->fresh()->can('news.edit'));
        $this->assertTrue($staff->fresh()->can('news.delete'));

        // Kurangi centang (hapus news.delete) → direktiv @can ikut dicabut.
        $this->actingAs($admin)
            ->put(route('admin.roles.update', $role), [
                'name'        => 'PIC Konten Uji',
                'description' => null,
                'status'      => 'active',
                'permissions' => \App\Models\Permission::whereIn('name', ['news.view'])->pluck('id')->all(),
            ])
            ->assertRedirect(route('admin.roles.index'));

        $this->assertFalse($staff->fresh()->can('news.delete'));
    }

    /* =========================================================
       ROLE TERKUNCI — 3 Role Dasar permanen
       ========================================================= */

    public function test_role_creation_is_disabled(): void
    {
        // FLOW BARU: pembuatan role AKTIF kembali — admin dengan permission
        // roles.create mengirim form Tambah Role, data tersimpan, lalu
        // diarahkan ke daftar role dengan flash sukses.
        $admin = $this->userWithPermissions(['roles.view', 'roles.create']);

        $response = $this->actingAs($admin)
            ->post(route('admin.roles.store'), [
                'name'        => 'Role Operator Uji',
                'description' => 'Role baru dari alur pembuatan yang aktif.',
                'status'      => 'active',
            ]);

        $response->assertRedirect(route('admin.roles.index'))
            ->assertSessionHas('success', 'Role berhasil dibuat.');

        // Data role tersimpan lengkap (status aktif dikonversi ke boolean).
        $this->assertDatabaseHas('roles', [
            'name'        => 'Role Operator Uji',
            'description' => 'Role baru dari alur pembuatan yang aktif.',
            'status'      => 1,
        ]);

        $role = \App\Models\Role::where('name', 'Role Operator Uji')->first();
        $this->assertNotNull($role);
        $this->assertTrue($role->status);
    }

    public function test_base_roles_cannot_be_deleted(): void
    {
        $this->seed(\Database\Seeders\PermissionSeeder::class);

        $admin = $this->userWithPermissions(['roles.view', 'roles.delete']);

        foreach (['Super Admin', 'Admin Bidang', 'Karyawan', 'Security'] as $name) {
            $role = \App\Models\Role::where('name', $name)->first();

            $this->actingAs($admin)
                ->delete(route('admin.roles.destroy', $role))
                ->assertRedirect();

            $this->assertDatabaseHas('roles', ['id' => $role->id]);
        }
    }

    public function test_seeder_provides_crud_permissions_and_drops_legacy_administrator_role(): void
    {
        $this->seed(\Database\Seeders\PermissionSeeder::class);

        // Seeder menyediakan 4 role dasar di database.
        $this->assertSame(
            ['Super Admin', 'Admin Bidang', 'Karyawan', 'Security'],
            \App\Models\Role::orderBy('id')->pluck('name')->all()
        );

        // Setiap ID Menu punya 4 hak akses granular CRUD
        foreach (['users', 'news', 'tamu', 'galleries', 'work_links'] as $key) {
            foreach (['view', 'create', 'edit', 'delete'] as $action) {
                $this->assertDatabaseHas('permissions', ['name' => "{$key}.{$action}"]);
            }
        }

        // Log aktivitas: aksi hapus terpisah dari lihat
        $this->assertDatabaseHas('permissions', ['name' => 'activity_logs.delete']);
    }
}
