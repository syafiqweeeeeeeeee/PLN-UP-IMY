<?php

namespace Tests\Feature;

use App\Models\Announcement;
use App\Models\Bidang;
use App\Models\Department;
use App\Models\Jabatan;
use App\Models\Role;
use App\Models\User;
use App\Models\WorkLink;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * RBAC — Super Admin & Admin Bidang (Admin Delegasi per Bidang).
 *
 * 1. Role & menu:  Super Admin = akses penuh; Admin Bidang hanya
 *    Pengumuman Internal + Link Kerja (menu sensitif disembunyikan
 *    dan routes diblokir).
 * 2. Data scoping: Admin Bidang terikat users.department_id —
 *    Read difilter, Create dipaksa bidangnya, Edit/Delete data
 *    bidang lain → 403.
 */
class RbacDelegasiTest extends TestCase
{
    use RefreshDatabase;

    private function makeRole(string $name, array $permissions): Role
    {
        $role = Role::firstOrCreate(
            ['name' => $name],
            ['description' => "Role {$name}", 'status' => true]
        );

        foreach ($permissions as $permission) {
            $perm = \App\Models\Permission::firstOrCreate(
                ['name' => $permission],
                ['display_name' => $permission, 'module' => 'Test']
            );
            $role->permissions()->syncWithoutDetaching([$perm->id]);
        }

        return $role;
    }

    private function superAdmin(): User
    {
        $role = $this->makeRole('Super Admin', [
            'dashboard.view', 'users.view', 'users.create', 'users.edit', 'users.delete',
            'roles.view', 'news.view', 'news.create', 'tamu.view',
            'activity_logs.view',
            'announcements.view', 'announcements.create', 'announcements.edit', 'announcements.delete', 'announcements.publish',
            'work_links.view', 'work_links.create', 'work_links.edit', 'work_links.delete',
        ]);

        $user = User::factory()->create(['role' => 'Super Admin', 'role_id' => $role->id]);
        $user->roles()->sync([$role->id]);

        return $user;
    }

    private function adminBidang(string $department, array $permissions = []): User
    {
        $role = $this->makeRole('Admin Bidang', array_merge([
            'dashboard.view',
            'announcements.view', 'announcements.create', 'announcements.edit', 'announcements.delete', 'announcements.publish',
            'work_links.view', 'work_links.create', 'work_links.edit', 'work_links.delete',
        ], $permissions));

        $departmentId = Department::byCode($department)?->id ?? Department::create([
            'code' => $department, 'name' => ucfirst($department), 'is_active' => true,
        ])->id;

        $user = User::factory()->create([
            'role'          => 'Admin Bidang',
            'role_id'       => $role->id,
            'department'    => $department,
            'department_id' => $departmentId,
        ]);
        $user->roles()->sync([$role->id]);

        return $user;
    }

    /* =========================================================
       1. HAK AKSES MENU & ROUTES
       ========================================================= */

    public function test_admin_bidang_blocked_from_sensitive_menus_and_routes(): void
    {
        $admin = $this->adminBidang('operasi', ['users.view', 'roles.view']);

        // Middleware role.scope:super_admin memblokir manajemen user/role.
        $this->actingAs($admin)->get(route('admin.users.create'))->assertForbidden();
        $this->actingAs($admin)->post(route('admin.users.store'), [])->assertForbidden();
        $this->actingAs($admin)->get(route('admin.roles.index'))->assertForbidden();

        // Route fitur Halaman/Menu sudah dihapus total — bukan sekadar 403.
        $this->actingAs($admin)->get('/admin/pages')->assertNotFound();
        $this->actingAs($admin)->get('/admin/menus')->assertNotFound();
    }

    public function test_admin_bidang_with_tamu_permission_can_access_tamu(): void
    {
        // Data Tamu bukan lagi modul sensitif — Admin Bidang dengan
        // permission tamu.view boleh mengakses buku tamu.
        $admin = $this->adminBidang('operasi', ['tamu.view']);

        $this->actingAs($admin)->get(route('admin.tamu.index'))->assertOk();
    }

    public function test_super_admin_has_full_access(): void
    {
        $admin = $this->superAdmin();

        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk();
        $this->actingAs($admin)->get(route('admin.users.create'))->assertOk();
        $this->actingAs($admin)->get(route('admin.roles.index'))->assertOk();
        $this->actingAs($admin)->get(route('admin.announcements.index'))->assertOk();
        $this->actingAs($admin)->get(route('admin.work-links.index'))->assertOk();
    }

    public function test_admin_bidang_without_department_binding_is_blocked(): void
    {
        // Admin Bidang tanpa department_id/department → diblokir modul bidang.
        $role = $this->makeRole('Admin Bidang', ['dashboard.view', 'work_links.view']);
        $user = User::factory()->create(['role' => 'Admin Bidang', 'role_id' => $role->id]);
        $user->roles()->sync([$role->id]);

        $this->actingAs($user)
            ->get(route('admin.work-links.index'))
            ->assertForbidden();
    }

    public function test_sidebar_hides_sensitive_menus_for_admin_bidang(): void
    {
        $html = $this->actingAs($this->adminBidang('operasi'))
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->getContent();

        // Menu relevan tampil.
        $this->assertStringContainsString('Pengumuman Internal', $html);
        $this->assertStringContainsString('Link Kerja', $html);

        // Menu sensitif disembunyikan.
        $this->assertStringNotContainsString('>Data Tamu<', $html);
        $this->assertStringNotContainsString('>Pengguna<', $html);
        $this->assertStringNotContainsString('>Role<', $html);
        $this->assertStringNotContainsString('Log Aktivitas<', $html);
    }

    public function test_sidebar_shows_all_menus_for_super_admin(): void
    {
        $html = $this->actingAs($this->superAdmin())
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('Data Tamu', $html);
        $this->assertStringContainsString('>Berita<', $html);
        $this->assertStringContainsString('>Pengguna<', $html);
        $this->assertStringContainsString('Log Aktivitas', $html);

        // Fitur Halaman & Menu sudah dihapus — tidak boleh ada di sidebar.
        $this->assertStringNotContainsString('>Halaman<', $html);
        $this->assertStringNotContainsString('>Menu<', $html);
    }

    /* =========================================================
       2. DYNAMIC DATA SCOPING — LINK KERJA
       ========================================================= */

    public function test_admin_bidang_work_links_index_is_scoped_to_own_department(): void
    {
        // REVISI ARSITEKTUR (global scope): read Admin Bidang kini
        // otomatis terfilter bidangnya + link 'umum' — bukan katalog penuh.
        WorkLink::create(['title' => 'Link Operasi', 'url' => 'https://ops.co.id', 'category' => 'khusus', 'department' => 'operasi', 'is_active' => true]);
        WorkLink::create(['title' => 'Link Pemeliharaan', 'url' => 'https://pml.co.id', 'category' => 'khusus', 'department' => 'pemeliharaan', 'is_active' => true]);
        WorkLink::create(['title' => 'Link Umum Bersama', 'url' => 'https://umum.co.id', 'category' => 'umum', 'is_active' => true]);

        $html = $this->actingAs($this->adminBidang('operasi'))
            ->get(route('admin.work-links.index'))
            ->assertOk()
            ->getContent();

        // Milik bidangnya + link umum terlihat.
        $this->assertStringContainsString('Link Operasi', $html);
        $this->assertStringContainsString('Link Umum Bersama', $html);

        // Bidang lain terfilter otomatis oleh global scope.
        $this->assertStringNotContainsString('Link Pemeliharaan', $html);
    }

    /* =========================================================
       4b. GLOBAL SCOPE DATA SCOPING — KARYAWAN & BYPASS
       Isolasi data diikat atribut bidang_id/sub_bidang_id user
       (bukan banyak role). Super Admin & Senior Manager bypass.
       ========================================================= */

    private function karyawanWithHierarchy(?string $department, ?string $level, ?string $sub = null): User
    {
        $role = $this->makeRole('Karyawan', []);

        $departmentId = $department !== null
            ? (Department::byCode($department)?->id ?? Department::create([
                'code' => $department, 'name' => ucfirst($department), 'is_active' => true,
            ])->id)
            : null;

        $user = User::factory()->create([
            'role'           => 'Karyawan',
            'role_id'        => $role->id,
            'level_jabatan'  => $level,
            'department'     => $department,
            'department_id'  => $departmentId,
            'sub_department' => $sub,
        ]);
        $user->roles()->sync([$role->id]);

        return $user;
    }

    public function test_karyawan_manager_bidang_scoped_to_own_department_links(): void
    {
        WorkLink::create(['title' => 'Link Umum A', 'url' => 'https://u.co.id', 'category' => 'umum', 'is_active' => true]);
        WorkLink::create(['title' => 'Link Ops Bidang', 'url' => 'https://ops.co.id', 'category' => 'khusus', 'department' => 'operasi', 'is_active' => true]);
        WorkLink::create(['title' => 'Link Ops Sub Lain', 'url' => 'https://ops2.co.id', 'category' => 'khusus', 'department' => 'operasi', 'sub_department' => 'asmen_prod_b', 'is_active' => true]);
        WorkLink::create(['title' => 'Link Pemeliharaan', 'url' => 'https://pml.co.id', 'category' => 'khusus', 'department' => 'pemeliharaan', 'is_active' => true]);

        $this->actingAs($this->karyawanWithHierarchy('operasi', 'manager_bidang'));

        $titles = WorkLink::query()->pluck('title')->all();

        $this->assertContains('Link Umum A', $titles);
        $this->assertContains('Link Ops Bidang', $titles);
        $this->assertContains('Link Ops Sub Lain', $titles); // Manager membawahi semua sub
        $this->assertNotContains('Link Pemeliharaan', $titles);
    }

    public function test_karyawan_staf_locked_to_own_sub_bidang_links(): void
    {
        WorkLink::create(['title' => 'Link Umum A', 'url' => 'https://u.co.id', 'category' => 'umum', 'is_active' => true]);
        WorkLink::create(['title' => 'Link Ops Bidang', 'url' => 'https://ops.co.id', 'category' => 'khusus', 'department' => 'operasi', 'is_active' => true]);
        WorkLink::create(['title' => 'Link Prod A', 'url' => 'https://pa.co.id', 'category' => 'khusus', 'department' => 'operasi', 'sub_department' => 'asmen_prod_a', 'is_active' => true]);
        WorkLink::create(['title' => 'Link Prod B', 'url' => 'https://pb.co.id', 'category' => 'khusus', 'department' => 'operasi', 'sub_department' => 'asmen_prod_b', 'is_active' => true]);

        $this->actingAs($this->karyawanWithHierarchy('operasi', 'staf', 'asmen_prod_a'));

        $titles = WorkLink::query()->pluck('title')->all();

        $this->assertSame(['Link Umum A', 'Link Prod A'], $titles);
    }

    public function test_senior_manager_bypasses_data_scoping(): void
    {
        WorkLink::create(['title' => 'Link Operasi', 'url' => 'https://ops.co.id', 'category' => 'khusus', 'department' => 'operasi', 'is_active' => true]);
        WorkLink::create(['title' => 'Link Pemeliharaan', 'url' => 'https://pml.co.id', 'category' => 'khusus', 'department' => 'pemeliharaan', 'is_active' => true]);

        // Senior Manager: view-only seluruh bidang — tanpa pengikatan bidang.
        $this->actingAs($this->karyawanWithHierarchy(null, 'senior_manager'));

        $titles = WorkLink::query()->pluck('title')->all();

        $this->assertContains('Link Operasi', $titles);
        $this->assertContains('Link Pemeliharaan', $titles);
    }

    public function test_karyawan_with_bidang_sees_scoped_announcements(): void
    {
        $ops = Department::byCode('operasi')->id;
        $pml = Department::byCode('pemeliharaan')->id;

        Announcement::create(['title' => 'Pengumuman Ops', 'slug' => 'pg-scope-ops', 'category' => 'umum', 'excerpt' => 'e', 'department_id' => $ops, 'is_published' => true]);
        Announcement::create(['title' => 'Pengumuman PML', 'slug' => 'pg-scope-pml', 'category' => 'umum', 'excerpt' => 'e', 'department_id' => $pml, 'is_published' => true]);
        Announcement::create(['title' => 'Pengumuman Global', 'slug' => 'pg-scope-global', 'category' => 'umum', 'excerpt' => 'e', 'department_id' => null, 'is_published' => true]);

        $this->actingAs($this->karyawanWithHierarchy('operasi', 'manager_bidang'));

        $titles = Announcement::query()->pluck('title')->all();

        $this->assertContains('Pengumuman Ops', $titles);
        $this->assertContains('Pengumuman Global', $titles); // global = semua bidang
        $this->assertNotContains('Pengumuman PML', $titles);
    }

    public function test_announcement_targeted_to_master_bidang_is_delivered_to_matching_karyawan(): void
    {
        $induk = Bidang::create(['nama' => 'BIDANG ENJINIRING', 'department_code' => 'engineering']);
        $subA = Bidang::create(['nama' => 'SUB BIDANG SYSTEM OWNER', 'parent_id' => $induk->id, 'department_code' => 'engineering']);
        $subB = Bidang::create(['nama' => 'SUB BIDANG CBM', 'parent_id' => $induk->id, 'department_code' => 'engineering']);
        $engineeringId = Department::byCode('engineering')?->id ?? Department::create([
            'code' => 'engineering', 'name' => 'Engineering', 'is_active' => true,
        ])->id;

        $this->actingAs($this->superAdmin())
            ->post(route('admin.announcements.store'), [
                'title' => 'Pengumuman System Owner',
                'category' => 'teknis',
                'excerpt' => 'Khusus unit System Owner.',
                'target_publication' => 'portal',
                'bidang_id' => $subA->id,
                'is_published' => '1',
            ])->assertRedirect(route('admin.announcements.index'));

        $announcement = Announcement::withoutGlobalScopes()
            ->where('title', 'Pengumuman System Owner')->firstOrFail();
        $this->assertSame((int) $subA->id, (int) $announcement->bidang_id);
        $this->assertSame((int) $engineeringId, (int) $announcement->department_id);

        // Karyawan di bidang target melihat pengumuman.
        $staffA = $this->karyawanWithHierarchy('engineering', 'staf', 'asmen_so');
        $staffA->update(['bidang_id' => $subA->id]);
        $this->actingAs($staffA);
        $this->assertContains('Pengumuman System Owner', Announcement::query()->pluck('title')->all());

        // Karyawan di sub-bidang lain tidak melihat.
        $staffB = $this->karyawanWithHierarchy('engineering', 'staf', 'asmen_cbm');
        $staffB->update(['bidang_id' => $subB->id]);
        $this->actingAs($staffB);
        $this->assertNotContains('Pengumuman System Owner', Announcement::query()->pluck('title')->all());

        // Atasan/bidang induk tetap melihat target di bawahnya.
        $manager = $this->karyawanWithHierarchy('engineering', 'manager_bidang');
        $manager->update(['bidang_id' => $induk->id]);
        $this->actingAs($manager);
        $this->assertContains('Pengumuman System Owner', Announcement::query()->pluck('title')->all());
    }

    public function test_admin_bidang_create_uses_own_master_bidang(): void
    {
        $induk = Bidang::create(['nama' => 'BIDANG ENJINIRING', 'department_code' => 'engineering']);
        $sub = Bidang::create(['nama' => 'SUB BIDANG SYSTEM OWNER', 'parent_id' => $induk->id, 'department_code' => 'engineering']);
        $engineeringId = Department::byCode('engineering')?->id ?? Department::create([
            'code' => 'engineering', 'name' => 'Engineering', 'is_active' => true,
        ])->id;

        $admin = $this->adminBidang('engineering');
        $admin->update(['bidang_id' => $sub->id]);

        $this->actingAs($admin)
            ->post(route('admin.announcements.store'), [
                'title' => 'Instruksi System Owner',
                'category' => 'teknis',
                'excerpt' => 'Instruksi internal.',
                'target_audience' => 'bidang',
                'is_published' => '1',
            ])->assertRedirect(route('admin.announcements.index'));

        $this->assertDatabaseHas('announcements', [
            'title' => 'Instruksi System Owner',
            'bidang_id' => $sub->id,
            'department_id' => $engineeringId,
        ]);
    }

    public function test_public_landing_announcements_ignore_data_scoping(): void
    {
        // Landing page publik TIDAK boleh terkena scoping — konten publik
        // dikurasi target_publication, bukan bidang pengunjung.
        $ops = Department::byCode('operasi')->id;
        $pml = Department::byCode('pemeliharaan')->id;

        Announcement::create(['title' => 'Publik Ops', 'slug' => 'pg-pub-ops', 'category' => 'umum', 'excerpt' => 'e', 'department_id' => $ops, 'is_published' => true, 'target_publication' => 'public', 'published_at' => now()]);
        Announcement::create(['title' => 'Publik PML', 'slug' => 'pg-pub-pml', 'category' => 'umum', 'excerpt' => 'e', 'department_id' => $pml, 'is_published' => true, 'target_publication' => 'public', 'published_at' => now()]);

        $html = $this->actingAs($this->adminBidang('operasi'))
            ->get(route('pengumuman'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('Publik Ops', $html);
        $this->assertStringContainsString('Publik PML', $html);
    }

    public function test_super_admin_bypasses_data_scoping_on_queries(): void
    {
        WorkLink::create(['title' => 'Link Operasi', 'url' => 'https://ops.co.id', 'category' => 'khusus', 'department' => 'operasi', 'is_active' => true]);
        WorkLink::create(['title' => 'Link Pemeliharaan', 'url' => 'https://pml.co.id', 'category' => 'khusus', 'department' => 'pemeliharaan', 'is_active' => true]);

        $this->actingAs($this->superAdmin());

        $this->assertCount(2, WorkLink::query()->get());
    }

    public function test_admin_bidang_announcement_slug_generation_is_global_not_scoped(): void
    {
        // Slug harus unik lintas bidang — generateSlug bypass global scope.
        Announcement::create(['title' => 'Rapat Koordinasi', 'slug' => 'rapat-koordinasi', 'category' => 'umum', 'excerpt' => 'e', 'department_id' => Department::byCode('pemeliharaan')->id, 'is_published' => true]);

        $this->actingAs($this->adminBidang('operasi'));

        $this->assertSame('rapat-koordinasi-1', Announcement::generateSlug('Rapat Koordinasi'));
    }

    public function test_admin_bidang_create_forces_own_department(): void
    {
        // Coba manipulasi: kirim department bidang lain → tetap dipaksa operasi.
        $this->actingAs($this->adminBidang('operasi'))
            ->post(route('admin.work-links.store'), [
                'title' => 'Link Coba Manipulasi',
                'url' => 'https://manipulasi.co.id',
                'category' => 'khusus',
                'department' => 'pemeliharaan',
                'sub_department' => null,
                'is_active' => '1',
            ])->assertRedirect(route('admin.work-links.index'));

        $this->assertDatabaseHas('work_links', [
            'title' => 'Link Coba Manipulasi',
            'department' => 'operasi',
        ]);
    }

    public function test_admin_bidang_cannot_hijack_target_via_bidang_id(): void
    {
        Bidang::create(['nama' => 'BIDANG OPERASI', 'department_code' => 'operasi']);
        $pml = Bidang::create(['nama' => 'BIDANG PEMELIHARAAN', 'department_code' => 'pemeliharaan']);

        // Admin Bidang legacy (tanpa users.bidang_id) mengirim bidang lain.
        $this->actingAs($this->adminBidang('operasi'))
            ->post(route('admin.work-links.store'), [
                'title' => 'Link Coba Hijack',
                'url' => 'https://hijack.co.id',
                'category' => 'khusus',
                'bidang_id' => $pml->id,
                'is_active' => '1',
            ])->assertRedirect(route('admin.work-links.index'));

        // Tetap dipaksa ke bidang sendiri (relasi master ikut dipetakan).
        $this->assertDatabaseHas('work_links', [
            'title' => 'Link Coba Hijack',
            'department' => 'operasi',
            'bidang_id' => Bidang::where('nama', 'BIDANG OPERASI')->value('id'),
        ]);
        $this->assertDatabaseMissing('work_links', [
            'title' => 'Link Coba Hijack',
            'bidang_id' => $pml->id,
        ]);
    }

    public function test_admin_bidang_cannot_edit_or_delete_other_department_link(): void
    {
        $foreign = WorkLink::create(['title' => 'Link Milik PML', 'url' => 'https://pml.co.id', 'category' => 'khusus', 'department' => 'pemeliharaan', 'is_active' => true]);

        $this->actingAs($this->adminBidang('operasi'))
            ->get(route('admin.work-links.edit', $foreign))
            ->assertForbidden();

        $this->actingAs($this->adminBidang('operasi'))
            ->put(route('admin.work-links.update', $foreign), ['title' => 'Diretas', 'url' => 'https://x.co.id', 'category' => 'umum'])
            ->assertForbidden();

        $this->actingAs($this->adminBidang('operasi'))
            ->delete(route('admin.work-links.destroy', $foreign))
            ->assertForbidden();

        $this->assertSame('Link Milik PML', $foreign->fresh()->title);
    }

    public function test_admin_bidang_can_edit_own_department_link(): void
    {
        $own = WorkLink::create(['title' => 'Link Milik Ops', 'url' => 'https://ops.co.id', 'category' => 'khusus', 'department' => 'operasi', 'is_active' => true]);

        $this->actingAs($this->adminBidang('operasi'))
            ->put(route('admin.work-links.update', $own), [
                'title' => 'Link Milik Ops (Baru)',
                'url' => 'https://ops2.co.id',
                'category' => 'khusus',
                'department' => 'operasi',
                'sub_department' => 'asmen_prod_a',
                'is_active' => '1',
            ])->assertRedirect(route('admin.work-links.index'));

        $this->assertSame('Link Milik Ops (Baru)', $own->fresh()->title);
    }

    public function test_admin_bidang_can_manage_umum_links(): void
    {
        // Link 'umum' dikelola semua Admin Bidang (tambah/edit/hapus).
        $umum = WorkLink::create(['title' => 'Link Umum Bersama', 'url' => 'https://umum.co.id', 'category' => 'umum', 'is_active' => true]);

        $admin = $this->adminBidang('operasi');

        $this->actingAs($admin)
            ->put(route('admin.work-links.update', $umum), [
                'title'    => 'Link Umum Bersama (Baru)',
                'url'      => 'https://umum2.co.id',
                'category' => 'umum',
                'is_active' => '1',
            ])->assertRedirect(route('admin.work-links.index'));

        $this->assertSame('Link Umum Bersama (Baru)', $umum->fresh()->title);

        $this->actingAs($admin)
            ->delete(route('admin.work-links.destroy', $umum))
            ->assertRedirect(route('admin.work-links.index'));

        $this->assertDatabaseMissing('work_links', ['id' => $umum->id]);
    }

    public function test_admin_bidang_cannot_take_over_foreign_link_via_update(): void
    {
        // Manipulasi: update link miliknya sambil mengirim department bidang
        // lain → tetap dipaksa kembali ke bidangnya (anti migrasi data).
        $own = WorkLink::create(['title' => 'Link Milik Ops', 'url' => 'https://ops.co.id', 'category' => 'khusus', 'department' => 'operasi', 'is_active' => true]);

        $this->actingAs($this->adminBidang('operasi'))
            ->put(route('admin.work-links.update', $own), [
                'title'      => 'Coba Pindah Bidang',
                'url'        => 'https://ops.co.id',
                'category'   => 'khusus',
                'department' => 'pemeliharaan',
                'is_active'  => '1',
            ])->assertRedirect(route('admin.work-links.index'));

        $this->assertSame('operasi', $own->fresh()->department);
    }

    public function test_work_link_form_limits_bidang_options_to_admin_unit(): void
    {
        $ops = Bidang::create(['nama' => 'BIDANG OPERASI', 'department_code' => 'operasi']);
        Jabatan::create([
            'nama' => 'ASSISTANT MANAGER PRODUKSI A',
            'bidang_id' => $ops->id,
        ]);
        Bidang::create(['nama' => 'BIDANG PEMELIHARAAN', 'department_code' => 'pemeliharaan']);

        $admin = $this->adminBidang('operasi');
        $admin->update(['bidang_id' => $ops->id]);

        $html = $this->actingAs($admin)
            ->get(route('admin.work-links.create'))
            ->assertOk()
            ->getContent();

        // Bidang dari Master Bidang dibatasi unit kerja admin; dropdown
        // Sub-Bidang sudah dihapus dari form.
        $this->assertStringContainsString('id="bidang_id" name="bidang_id" class="form-input"', $html);
        $this->assertStringContainsString('BIDANG OPERASI', $html);
        $this->assertStringNotContainsString('id="jabatan_id"', $html);
        $this->assertStringNotContainsString('BIDANG PEMELIHARAAN', $html);
    }

    public function test_work_link_form_locks_bidang_for_sub_scoped_admin(): void
    {
        $ops = Bidang::create(['nama' => 'BIDANG OPERASI', 'department_code' => 'operasi']);
        $sub = Bidang::create([
            'nama' => 'SUB BIDANG PRODUKSI A',
            'parent_id' => $ops->id,
            'department_code' => 'operasi',
            'sub_department_code' => 'asmen_prod_a',
        ]);

        $admin = $this->adminBidang('operasi');
        $admin->update([
            'bidang_id' => $sub->id,
            'sub_department' => 'asmen_prod_a',
        ]);

        $html = $this->actingAs($admin)
            ->get(route('admin.work-links.create'))
            ->assertOk()
            ->getContent();

        // Akun terkunci sub-bidang: select disabled + hidden input.
        $this->assertStringContainsString('disabled', $html);
        $this->assertStringContainsString('name="bidang_id" value="' . $sub->id . '"', $html);
        $this->assertStringContainsString('SUB BIDANG PRODUKSI A', $html);
    }

    public function test_work_link_targeted_to_bidang_induk_covers_all_sub_bidang(): void
    {
        $ops = Bidang::create(['nama' => 'BIDANG OPERASI', 'department_code' => 'operasi']);
        $prodA = Bidang::create([
            'nama' => 'SUB BIDANG PRODUKSI A',
            'parent_id' => $ops->id,
            'department_code' => 'operasi',
            'sub_department_code' => 'asmen_prod_a',
        ]);
        $pml = Bidang::create(['nama' => 'BIDANG PEMELIHARAAN', 'department_code' => 'pemeliharaan']);

        WorkLink::create(['title' => 'Link Induk Operasi', 'url' => 'https://ops.co.id', 'category' => 'khusus', 'bidang_id' => $ops->id, 'department' => 'operasi', 'is_active' => true]);
        WorkLink::create(['title' => 'Link Prod A', 'url' => 'https://pa.co.id', 'category' => 'khusus', 'bidang_id' => $prodA->id, 'department' => 'operasi', 'sub_department' => 'asmen_prod_a', 'is_active' => true]);
        WorkLink::create(['title' => 'Link Pemeliharaan', 'url' => 'https://pml.co.id', 'category' => 'khusus', 'bidang_id' => $pml->id, 'department' => 'pemeliharaan', 'is_active' => true]);

        // Manager Bidang terikat baris induk → mencakup seluruh sub-bidang.
        $user = $this->karyawanWithHierarchy('operasi', 'manager_bidang');
        $user->update(['bidang_id' => $ops->id]);

        $this->actingAs($user);

        $titles = WorkLink::query()->pluck('title')->all();

        $this->assertContains('Link Induk Operasi', $titles);
        $this->assertContains('Link Prod A', $titles);
        $this->assertNotContains('Link Pemeliharaan', $titles);
    }

    public function test_work_link_targeted_to_master_bidang_follows_user_binding(): void
    {
        $ops = Bidang::create(['nama' => 'BIDANG OPERASI', 'department_code' => 'operasi']);
        $prodA = Bidang::create([
            'nama' => 'SUB BIDANG PRODUKSI A',
            'parent_id' => $ops->id,
            'department_code' => 'operasi',
            'sub_department_code' => 'asmen_prod_a',
        ]);
        $prodB = Bidang::create([
            'nama' => 'SUB BIDANG PRODUKSI B',
            'parent_id' => $ops->id,
            'department_code' => 'operasi',
            'sub_department_code' => 'asmen_prod_b',
        ]);
        $pml = Bidang::create(['nama' => 'BIDANG PEMELIHARAAN', 'department_code' => 'pemeliharaan']);

        WorkLink::create(['title' => 'Link Prod A', 'url' => 'https://pa.co.id', 'category' => 'khusus', 'bidang_id' => $prodA->id, 'department' => 'operasi', 'sub_department' => 'asmen_prod_a', 'is_active' => true]);
        WorkLink::create(['title' => 'Link Prod B', 'url' => 'https://pb.co.id', 'category' => 'khusus', 'bidang_id' => $prodB->id, 'department' => 'operasi', 'sub_department' => 'asmen_prod_b', 'is_active' => true]);
        WorkLink::create(['title' => 'Link Pemeliharaan', 'url' => 'https://pml.co.id', 'category' => 'khusus', 'bidang_id' => $pml->id, 'department' => 'pemeliharaan', 'is_active' => true]);

        $user = $this->karyawanWithHierarchy('operasi', 'staf', 'asmen_prod_a');
        $user->update(['bidang_id' => $prodA->id]);

        $this->actingAs($user);

        $titles = WorkLink::query()->pluck('title')->all();

        // Hanya link yang menargetkan baris Bidang milik user.
        $this->assertContains('Link Prod A', $titles);
        $this->assertNotContains('Link Prod B', $titles);
        $this->assertNotContains('Link Pemeliharaan', $titles);
    }

    public function test_work_link_form_uses_bidang_and_sub_bidang_from_master(): void
    {
        // Struktur seperti data nyata: BUSINESS SUPPORT adalah anak UP dan
        // TIDAK punya sub-bidang sendiri — tetap harus muncul sebagai
        // pilihan Bidang (sumber Sub-Bidang-nya adalah Master Jabatan).
        $up = Bidang::create(['nama' => 'SM UP INDRAMAYU', 'department_code' => 'business_support']);
        $bidang = Bidang::create([
            'nama' => 'BIDANG BUSINESS SUPPORT',
            'parent_id' => $up->id,
            'department_code' => 'business_support',
        ]);
        $keuangan = Jabatan::create([
            'nama' => 'ASSISTANT MANAGER KEUANGAN',
            'bidang_id' => $bidang->id,
        ]);
        Jabatan::create([
            'nama' => 'JUNIOR OFFICER KEUANGAN',
            'bidang_id' => $bidang->id,
            'parent_id' => $keuangan->id,
        ]);

        $html = $this->actingAs($this->superAdmin())
            ->get(route('admin.work-links.create'))
            ->assertOk()
            ->getContent();

        // Bidang dari Master Bidang; dropdown Sub-Bidang sudah dihapus
        // karena pilihan Bidang sudah mencakup sub-bidang di bawahnya.
        $this->assertStringContainsString('id="bidang_id" name="bidang_id" class="form-input"', $html);
        $this->assertStringNotContainsString('id="jabatan_id"', $html);
        $this->assertStringNotContainsString('Semua Sub-Bidang', $html);
        $this->assertStringContainsString('BIDANG BUSINESS SUPPORT', $html);
        $this->assertStringContainsString('data-parent="' . $up->id . '"', $html);
        $this->assertStringContainsString('<option value="' . $bidang->id . '"', $html);
        $this->assertStringNotContainsString('JUNIOR OFFICER KEUANGAN', $html);
        $this->assertStringNotContainsString('name="sub_bidang_id"', $html);

        // Contoh pembersihan prefix gelar jabatan.
        $this->assertSame('KEUANGAN', Jabatan::subBidangLabel('ASSISTANT MANAGER KEUANGAN'));
        $this->assertSame('PENGADAAN', Jabatan::subBidangLabel('ASSISTANT MANAGER PENGADAAN'));
        $this->assertSame('K3', Jabatan::subBidangLabel('ASSISTANT MANAGER K3'));
        $this->assertSame('LINGKUNGAN', Jabatan::subBidangLabel('ASSISTANT MANAGER LINGKUNGAN'));
        $this->assertSame('BUSINESS SUPPORT', Jabatan::subBidangLabel('MANAGER BUSINESS SUPPORT'));
        $this->assertSame('UP INDRAMAYU', Jabatan::subBidangLabel('SENIOR MANAGER UP INDRAMAYU'));
        $this->assertSame('KEUANGAN', Jabatan::subBidangLabel('JUNIOR OFFICER KEUANGAN'));

        // Form Edit memilih kembali pasangan Bidang + Jabatan tersimpan.
        $link = WorkLink::create([
            'title' => 'Link Edit Target',
            'url' => 'https://edit-target.co.id',
            'category' => 'khusus',
            'bidang_id' => $bidang->id,
            'jabatan_id' => $keuangan->id,
            'is_active' => true,
        ]);

        $editHtml = $this->actingAs($this->superAdmin())
            ->get(route('admin.work-links.edit', $link))
            ->assertOk()
            ->getContent();

        $this->assertMatchesRegularExpression('/value="' . $bidang->id . '"[^>]*selected/s', $editHtml);
        $this->assertStringNotContainsString('id="jabatan_id"', $editHtml);
    }

    public function test_work_link_targeted_to_bidang_grants_access_to_all_staff_below(): void
    {
        $ops = Bidang::create(['nama' => 'BIDANG OPERASI', 'department_code' => 'operasi']);
        $prodA = Bidang::create([
            'nama' => 'SUB BIDANG PRODUKSI A',
            'parent_id' => $ops->id,
            'department_code' => 'operasi',
            'sub_department_code' => 'asmen_prod_a',
        ]);
        $prodB = Bidang::create([
            'nama' => 'SUB BIDANG PRODUKSI B',
            'parent_id' => $ops->id,
            'department_code' => 'operasi',
            'sub_department_code' => 'asmen_prod_b',
        ]);

        // Admin cukup memilih Bidang (Sub-Bidang dikosongkan).
        $this->actingAs($this->superAdmin())
            ->post(route('admin.work-links.store'), [
                'title' => 'Link Seluruh Bidang Operasi',
                'url' => 'https://ops-semua.co.id',
                'category' => 'khusus',
                'bidang_id' => $ops->id,
                'jabatan_id' => '',
                'is_active' => '1',
            ])->assertRedirect(route('admin.work-links.index'));

        $link = WorkLink::where('title', 'Link Seluruh Bidang Operasi')->firstOrFail();
        $this->assertSame((int) $ops->id, (int) $link->bidang_id);
        $this->assertNull($link->jabatan_id);

        // Staf di sub-bidang bawah OTOMATIS mendapat akses.
        $staf = $this->karyawanWithHierarchy('operasi', 'staf', 'asmen_prod_a');
        $staf->update(['bidang_id' => $prodA->id]);

        $this->actingAs($staf);
        $this->assertContains('Link Seluruh Bidang Operasi', WorkLink::query()->pluck('title')->all());

        app()->forgetInstance('portal.work_links');
        $portalNames = collect(\App\Services\PortalContentService::workLinksFor($staf))->pluck('name')->all();
        $this->assertContains('Link Seluruh Bidang Operasi', $portalNames);

        // Halaman Link Kerja portal ikut menampilkan link induk tersebut.
        $this->actingAs($staf)->get(route('karyawan.link'))
            ->assertOk()
            ->assertSee('Link Seluruh Bidang Operasi');

        // Atasan (Manager Bidang) juga melihat link tersebut.
        $manager = $this->karyawanWithHierarchy('operasi', 'manager_bidang');
        $manager->update(['bidang_id' => $ops->id]);

        $this->actingAs($manager);
        $this->assertContains('Link Seluruh Bidang Operasi', WorkLink::query()->pluck('title')->all());

        // Staf sub-bidang lain di bidang yang sama juga tercakup.
        $stafB = $this->karyawanWithHierarchy('operasi', 'staf', 'asmen_prod_b');
        $stafB->update(['bidang_id' => $prodB->id]);

        $this->actingAs($stafB);
        $this->assertContains('Link Seluruh Bidang Operasi', WorkLink::query()->pluck('title')->all());
    }

    public function test_work_link_targeted_to_sub_bidang_inherits_to_all_subordinates(): void
    {
        $bs = Bidang::create(['nama' => 'BIDANG BUSINESS SUPPORT', 'department_code' => 'business_support']);
        $pml = Bidang::create(['nama' => 'BIDANG PEMELIHARAAN', 'department_code' => 'pemeliharaan']);

        // Master Jabatan: Manager → Assistant Manager → Junior Officer.
        $managerJabatan = Jabatan::create([
            'nama' => 'MANAGER BUSINESS SUPPORT',
            'bidang_id' => $bs->id,
        ]);
        $amKeuangan = Jabatan::create([
            'nama' => 'ASSISTANT MANAGER KEUANGAN',
            'bidang_id' => $bs->id,
            'parent_id' => $managerJabatan->id,
        ]);
        $joKeuangan = Jabatan::create([
            'nama' => 'JUNIOR OFFICER KEUANGAN',
            'bidang_id' => $bs->id,
            'parent_id' => $amKeuangan->id,
        ]);
        $amPengadaan = Jabatan::create([
            'nama' => 'ASSISTANT MANAGER PENGADAAN',
            'bidang_id' => $bs->id,
            'parent_id' => $managerJabatan->id,
        ]);
        $joPengadaan = Jabatan::create([
            'nama' => 'JUNIOR OFFICER PENGADAAN',
            'bidang_id' => $bs->id,
            'parent_id' => $amPengadaan->id,
        ]);

        // Admin memilih Bidang BUSINESS SUPPORT + Sub-Bidang KEUANGAN.
        $this->actingAs($this->superAdmin())
            ->post(route('admin.work-links.store'), [
                'title' => 'Link Hanya Keuangan',
                'url' => 'https://hanya-keuangan.co.id',
                'category' => 'khusus',
                'bidang_id' => $bs->id,
                'jabatan_id' => $amKeuangan->id,
                'is_active' => '1',
            ])->assertRedirect(route('admin.work-links.index'));

        $link = WorkLink::where('title', 'Link Hanya Keuangan')->firstOrFail();
        $this->assertSame((int) $bs->id, (int) $link->bidang_id);
        $this->assertSame((int) $amKeuangan->id, (int) $link->jabatan_id);

        // Staf Junior Officer Keuangan — bawahan langsung — dapat akses.
        $joUser = $this->karyawanWithHierarchy('business_support', 'staf', 'asmen_keuangan');
        $joUser->update(['bidang_id' => $bs->id, 'jabatan_id' => $joKeuangan->id]);
        $this->actingAs($joUser);
        $this->assertContains('Link Hanya Keuangan', WorkLink::query()->pluck('title')->all());

        // Assistant Manager Keuangan (jabatan target) sendiri dapat akses.
        $amUser = $this->karyawanWithHierarchy('business_support', 'asisten_manager', 'asmen_keuangan');
        $amUser->update(['bidang_id' => $bs->id, 'jabatan_id' => $amKeuangan->id]);
        $this->actingAs($amUser);
        $this->assertContains('Link Hanya Keuangan', WorkLink::query()->pluck('title')->all());

        // Portal Karyawan menampilkan link + badge Sub-Bidang tanpa prefix
        // gelar jabatan (ASSISTANT MANAGER KEUANGAN → KEUANGAN).
        app()->forgetInstance('portal.work_links');
        $this->actingAs($amUser)->get(route('karyawan.link'))
            ->assertOk()
            ->assertSee('Link Hanya Keuangan')
            ->assertSee('KEUANGAN');

        // Staf sub-bidang lain (Pengadaan) tidak mendapat akses.
        $pengadaanUser = $this->karyawanWithHierarchy('business_support', 'staf', 'asmen_pengadaan');
        $pengadaanUser->update(['bidang_id' => $bs->id, 'jabatan_id' => $joPengadaan->id]);
        $this->actingAs($pengadaanUser);
        $this->assertNotContains('Link Hanya Keuangan', WorkLink::query()->pluck('title')->all());

        // Atasan (Manager Business Support) tetap melihat target di bawahnya.
        $managerUser = $this->karyawanWithHierarchy('business_support', 'manager_bidang');
        $managerUser->update(['bidang_id' => $bs->id, 'jabatan_id' => $managerJabatan->id]);
        $this->actingAs($managerUser);
        $this->assertContains('Link Hanya Keuangan', WorkLink::query()->pluck('title')->all());

        // Bidang lain sama sekali tidak melihat link tersebut.
        $pmlUser = $this->karyawanWithHierarchy('pemeliharaan', 'staf', 'asmen_listrik');
        $pmlUser->update(['bidang_id' => $pml->id]);
        $this->actingAs($pmlUser);
        $this->assertNotContains('Link Hanya Keuangan', WorkLink::query()->pluck('title')->all());
    }

    /* =========================================================
       3. DYNAMIC DATA SCOPING — PENGUMUMAN INTERNAL
       ========================================================= */

    public function test_admin_bidang_sees_only_own_department_announcements(): void
    {
        $ops = Department::byCode('operasi')->id;
        $pml = Department::byCode('pemeliharaan')->id;

        Announcement::create(['title' => 'Pengumuman Ops', 'slug' => 'pg-ops', 'category' => 'umum', 'excerpt' => 'e', 'department_id' => $ops, 'is_published' => true]);
        Announcement::create(['title' => 'Pengumuman PML', 'slug' => 'pg-pml', 'category' => 'umum', 'excerpt' => 'e', 'department_id' => $pml, 'is_published' => true]);
        Announcement::create(['title' => 'Pengumuman Global', 'slug' => 'pg-global', 'category' => 'umum', 'excerpt' => 'e', 'department_id' => null, 'is_published' => true]);

        $html = $this->actingAs($this->adminBidang('operasi'))
            ->get(route('admin.announcements.index'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('Pengumuman Ops', $html);
        $this->assertStringContainsString('Pengumuman Global', $html); // global terlihat semua
        $this->assertStringNotContainsString('Pengumuman PML', $html);
    }

    public function test_admin_bidang_create_announcement_bound_to_own_department(): void
    {
        $ops = Department::byCode('operasi');

        // Manipulasi department_id bidang lain → tetap dipaksa operasi.
        $this->actingAs($this->adminBidang('operasi'))
            ->post(route('admin.announcements.store'), [
                'title' => 'Pengumuman Uji Delegasi',
                'category' => 'umum',
                'excerpt' => 'Ringkasan.',
                'department_id' => Department::byCode('pemeliharaan')->id,
            ])->assertRedirect(route('admin.announcements.index'));

        $this->assertDatabaseHas('announcements', [
            'title' => 'Pengumuman Uji Delegasi',
            'department_id' => $ops->id,
        ]);
    }

    public function test_admin_bidang_cannot_touch_other_department_announcement(): void
    {
        $pml = Department::byCode('pemeliharaan')->id;

        $foreign = Announcement::create(['title' => 'Pengumuman PML', 'slug' => 'pg-pml', 'category' => 'umum', 'excerpt' => 'e', 'department_id' => $pml, 'is_published' => true]);

        $admin = $this->adminBidang('operasi');

        $this->actingAs($admin)->get(route('admin.announcements.show', $foreign))->assertForbidden();
        $this->actingAs($admin)->get(route('admin.announcements.edit', $foreign))->assertForbidden();
        $this->actingAs($admin)->put(route('admin.announcements.update', $foreign), ['title' => 'Diretas', 'category' => 'umum', 'excerpt' => 'e'])->assertForbidden();
        $this->actingAs($admin)->delete(route('admin.announcements.destroy', $foreign))->assertForbidden();
        $this->actingAs($admin)->post(route('admin.announcements.publish', $foreign))->assertForbidden();

        $this->assertSame('Pengumuman PML', $foreign->fresh()->title);
    }

    public function test_karyawan_announcement_show_menolak_pengumuman_bidang_lain(): void
    {
        $ops = Department::byCode('operasi')?->id ?? Department::create([
            'code' => 'operasi', 'name' => 'Operasi', 'is_active' => true,
        ])->id;
        $pml = Department::byCode('pemeliharaan')?->id ?? Department::create([
            'code' => 'pemeliharaan', 'name' => 'Pemeliharaan', 'is_active' => true,
        ])->id;

        $own = Announcement::create([
            'title' => 'Pengumuman Ops Karyawan', 'slug' => 'pg-ops-karyawan', 'category' => 'umum',
            'excerpt' => 'e', 'department_id' => $ops, 'is_published' => true,
        ]);
        $foreign = Announcement::create([
            'title' => 'Pengumuman PML Karyawan', 'slug' => 'pg-pml-karyawan', 'category' => 'umum',
            'excerpt' => 'e', 'department_id' => $pml, 'is_published' => true,
        ]);
        $global = Announcement::create([
            'title' => 'Pengumuman Global Karyawan', 'slug' => 'pg-global-karyawan', 'category' => 'umum',
            'excerpt' => 'e', 'department_id' => null, 'is_published' => true,
        ]);

        $user = $this->karyawanWithHierarchy('operasi', 'staf');
        $perm = \App\Models\Permission::firstOrCreate(
            ['name' => 'announcements.view'],
            ['display_name' => 'Lihat Pengumuman', 'module' => 'Test']
        );
        Role::where('name', 'Karyawan')->firstOrFail()->permissions()->syncWithoutDetaching([$perm->id]);

        $this->actingAs($user)->get(route('karyawan.announcements.show', $foreign))->assertForbidden();
        $this->actingAs($user)->get(route('karyawan.announcements.show', $own))->assertOk();
        $this->actingAs($user)->get(route('karyawan.announcements.show', $global))->assertOk();
    }

    public function test_super_admin_can_assign_owner_department_on_create(): void
    {
        $pml = Department::byCode('pemeliharaan')->id;

        $this->actingAs($this->superAdmin())
            ->post(route('admin.announcements.store'), [
                'title' => 'Pengumuman Untuk PML',
                'category' => 'umum',
                'excerpt' => 'Ringkasan.',
                'department_id' => $pml,
            ])->assertRedirect(route('admin.announcements.index'));

        $this->assertDatabaseHas('announcements', [
            'title' => 'Pengumuman Untuk PML',
            'department_id' => $pml,
        ]);
    }

    public function test_portal_still_shows_all_announcements_regardless_of_owner(): void
    {
        $ops = Department::byCode('operasi')->id;

        Announcement::create(['title' => 'Pengumuman Karyawan Ops', 'slug' => 'pg-kry-ops', 'category' => 'umum', 'excerpt' => 'e', 'target_publication' => 'portal', 'department_id' => $ops, 'is_published' => true, 'published_at' => now()]);

        // Portal Karyawan tetap melihat pengumuman apa pun pemilik bidangnya.
        $role = Role::firstOrCreate(['name' => 'Karyawan'], ['description' => 'Karyawan', 'status' => true]);
        $user = User::factory()->create(['role' => 'Karyawan', 'role_id' => $role->id]);
        $user->roles()->sync([$role->id]);

        $this->actingAs($user)->get(route('karyawan.informasi'))
            ->assertOk()
            ->assertSee('Pengumuman Karyawan Ops');
    }

    /* =========================================================
       4. SEEDER
       ========================================================= */

    public function test_permission_seeder_creates_super_admin_and_admin_bidang_roles(): void
    {
        $this->seed(\Database\Seeders\PermissionSeeder::class);

        $super = Role::where('name', 'Super Admin')->first();
        $bidang = Role::where('name', 'Admin Bidang')->first();

        $this->assertNotNull($super);
        $this->assertNotNull($bidang);

        // Super Admin: akses penuh (termasuk users & roles).
        $this->assertTrue($super->hasPermission('users.view'));
        $this->assertTrue($super->hasPermission('roles.view'));
        $this->assertTrue($super->hasPermission('work_links.view'));

        // Admin Bidang: hanya menu relevan — TANPA permission sensitif.
        $this->assertTrue($bidang->hasPermission('announcements.view'));
        $this->assertTrue($bidang->hasPermission('work_links.view'));
        $this->assertFalse($bidang->hasPermission('users.view'));
        $this->assertFalse($bidang->hasPermission('roles.view'));
        $this->assertFalse($bidang->hasPermission('tamu.view'));
        $this->assertFalse($bidang->hasPermission('galleries.view'));
    }

    public function test_permission_seeder_creates_security_role_with_tamu_access(): void
    {
        $this->seed(\Database\Seeders\PermissionSeeder::class);

        $security = Role::where('name', \App\Models\User::SECURITY_ROLE)->first();

        $this->assertNotNull($security);
        $this->assertTrue($security->status);
        $this->assertSame(Role::DASHBOARD_ADMIN, $security->dashboardType());

        foreach (['dashboard.view', 'tamu.view', 'tamu.create', 'tamu.edit', 'tamu.delete'] as $permission) {
            $this->assertTrue($security->hasPermission($permission), "Security harus punya {$permission}");
        }

        foreach (['users.view', 'roles.view', 'announcements.view', 'news.view', 'activity_logs.view'] as $permission) {
            $this->assertFalse($security->hasPermission($permission), "Security tidak boleh punya {$permission}");
        }
    }

    /* =========================================================
       5. ADMIN SDM (BIDANG BUSINESS SUPPORT)
       ========================================================= */

    public function test_sdm_admin_sidebar_shows_only_relevant_menus(): void
    {
        $html = $this->actingAs($this->adminBidang('business_support'))
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->getContent();

        // Menu utama relevan tampil.
        $this->assertStringContainsString('Dashboard', $html);
        $this->assertStringContainsString('Link Kerja', $html);
        $this->assertStringContainsString('Pengumuman Internal', $html);

        // Grup MANAJEMEN disembunyikan: label grup + menu-menusnya.
        $this->assertStringNotContainsString('Manajemen<', $html);
        $this->assertStringNotContainsString('>Pengguna<', $html);
        $this->assertStringNotContainsString('>Galeri<', $html);
        $this->assertStringNotContainsString('>Halaman<', $html);
    }

    public function test_sdm_admin_can_create_umum_and_department_announcements(): void
    {
        $admin = $this->adminBidang('business_support');
        $bsId = Department::byCode('business_support')->id;

        // Target Pembaca "Semua Karyawan (Umum)" → department_id NULL (global).
        $this->actingAs($admin)
            ->post(route('admin.announcements.store'), [
                'title'            => 'Edaran Cuti Bersama',
                'category'         => 'kepegawaian',
                'excerpt'          => 'Ketentuan cuti tahunan.',
                'target_audience'  => 'umum',
                'is_published'     => '1',
            ])->assertRedirect(route('admin.announcements.index'));

        $this->assertDatabaseHas('announcements', [
            'title'         => 'Edaran Cuti Bersama',
            'department_id' => null,
        ]);

        // Target Pembaca "Khusus Bidang" → tercatat milik Business Support.
        $this->actingAs($admin)
            ->post(route('admin.announcements.store'), [
                'title'            => 'Instruksi Internal SDM',
                'category'         => 'kepegawaian',
                'excerpt'          => 'Instruksi internal bidang.',
                'target_audience'  => 'bidang',
                'is_published'     => '1',
            ])->assertRedirect(route('admin.announcements.index'));

        $this->assertDatabaseHas('announcements', [
            'title'         => 'Instruksi Internal SDM',
            'department_id' => $bsId,
        ]);
    }

    public function test_announcement_form_shows_target_audience_for_admin_bidang(): void
    {
        $html = $this->actingAs($this->adminBidang('business_support'))
            ->get(route('admin.announcements.create'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('name="target_audience"', $html);
        $this->assertStringContainsString('Semua Karyawan (Umum)', $html);
        $this->assertStringContainsString('Khusus Bidang Business Support', $html);
    }

    public function test_announcement_form_has_no_target_audience_for_super_admin(): void
    {
        // Super Admin tetap memakai select "Bidang Pemilik" (bebas global/per bidang).
        $html = $this->actingAs($this->superAdmin())
            ->get(route('admin.announcements.create'))
            ->assertOk()
            ->getContent();

        $this->assertStringNotContainsString('name="target_audience"', $html);
    }

    public function test_sdm_admin_cannot_touch_other_department_announcements(): void
    {
        $ops = Department::byCode('operasi')->id;

        $foreign = Announcement::create([
            'title' => 'Pengumuman Ops', 'slug' => 'pg-ops-uji-sdm', 'category' => 'umum',
            'excerpt' => 'e', 'department_id' => $ops, 'is_published' => true,
        ]);

        $admin = $this->adminBidang('business_support');

        // Edit/delete pengumuman milik Admin Bidang lain → 403.
        $this->actingAs($admin)->get(route('admin.announcements.edit', $foreign))->assertForbidden();
        $this->actingAs($admin)->delete(route('admin.announcements.destroy', $foreign))->assertForbidden();

        $this->assertSame('Pengumuman Ops', $foreign->fresh()->title);
    }

    public function test_sdm_admin_can_edit_own_and_global_announcements(): void
    {
        $bsId = Department::byCode('business_support')->id;

        $own = Announcement::create([
            'title' => 'Pengumuman BS', 'slug' => 'pg-bs-uji', 'category' => 'umum',
            'excerpt' => 'e', 'department_id' => $bsId, 'is_published' => true,
        ]);
        $global = Announcement::create([
            'title' => 'Pengumuman Global', 'slug' => 'pg-global-uji', 'category' => 'umum',
            'excerpt' => 'e', 'department_id' => null, 'is_published' => true,
        ]);

        $admin = $this->adminBidang('business_support');

        $this->actingAs($admin)
            ->put(route('admin.announcements.update', $own), [
                'title' => 'Pengumuman BS (Baru)', 'category' => 'umum', 'excerpt' => 'e',
            ])->assertRedirect(route('admin.announcements.index'));

        $this->assertSame('Pengumuman BS (Baru)', $own->fresh()->title);

        // Pengumuman global (NULL) juga boleh dikelola — pola existing.
        $this->actingAs($admin)
            ->put(route('admin.announcements.update', $global), [
                'title' => 'Pengumuman Global (Baru)', 'category' => 'umum', 'excerpt' => 'e',
            ])->assertRedirect(route('admin.announcements.index'));

        $this->assertSame('Pengumuman Global (Baru)', $global->fresh()->title);
    }
}
