<?php

namespace Tests\Feature;

use App\Models\Announcement;
use App\Models\Bidang;
use App\Models\Department;
use App\Models\News;
use App\Models\Role;
use App\Models\TamuNotifikasi;
use App\Models\User;
use App\Models\WorkLink;
use App\Services\TamuNotifikasiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PortalNotifikasiTargetTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $name, array $attributes = []): User
    {
        $role = Role::firstOrCreate(
            ['name' => 'Karyawan'],
            ['description' => 'Pengguna internal / karyawan', 'status' => true]
        );

        $user = User::factory()->create(array_merge([
            'name' => $name,
            'role' => 'Karyawan',
            'is_active' => true,
        ], $attributes));
        $user->role_id = $role->id;
        $user->save();
        $user->roles()->sync([$role->id]);

        return $user;
    }

    private function department(string $code): Department
    {
        return Department::firstOrCreate(
            ['code' => $code],
            ['name' => ucfirst($code), 'is_active' => true]
        );
    }

    private function news(array $overrides = []): News
    {
        return News::create(array_merge([
            'title' => 'Berita Portal Uji',
            'slug' => 'berita-portal-uji-' . uniqid(),
            'category' => 'umum',
            'excerpt' => 'Ringkasan berita',
            'is_published' => true,
            'target_publication' => 'portal',
            'published_at' => now(),
        ], $overrides));
    }

    private function announcement(array $overrides = []): Announcement
    {
        return Announcement::create(array_merge([
            'title' => 'Pengumuman Portal Uji',
            'slug' => 'pengumuman-portal-uji-' . uniqid(),
            'category' => 'umum',
            'excerpt' => 'Ringkasan pengumuman',
            'is_published' => true,
            'target_publication' => 'portal',
            'published_at' => now(),
        ], $overrides));
    }

    public function test_berita_umum_terkirim_ke_semua_karyawan_aktif(): void
    {
        $a = $this->user('Karyawan A');
        $b = $this->user('Karyawan B');
        $nonaktif = $this->user('Karyawan Nonaktif', ['is_active' => false]);

        $news = $this->news();

        foreach ([$a, $b] as $user) {
            $this->assertDatabaseHas('tamu_notifikasis', [
                'user_id' => $user->id,
                'type' => 'berita',
                'source_id' => $news->id,
            ]);
        }

        $this->assertDatabaseMissing('tamu_notifikasis', [
            'user_id' => $nonaktif->id,
            'type' => 'berita',
            'source_id' => $news->id,
        ]);
    }

    public function test_berita_target_publik_tidak_dikirim_ke_portal(): void
    {
        $this->user('Karyawan A');
        $this->news(['target_publication' => 'public']);

        $this->assertSame(0, TamuNotifikasi::where('type', 'berita')->count());
    }

    public function test_pengumuman_umum_terkirim_semua_tetapi_pengumuman_bidang_terbatas(): void
    {
        $ops = $this->department('operasi');
        $pml = $this->department('pemeliharaan');

        $opsUser = $this->user('Karyawan Operasi', [
            'department' => 'operasi',
            'department_id' => $ops->id,
            'level_jabatan' => 'manager_bidang',
        ]);
        $pmlUser = $this->user('Karyawan Pemeliharaan', [
            'department' => 'pemeliharaan',
            'department_id' => $pml->id,
            'level_jabatan' => 'manager_bidang',
        ]);

        $umum = $this->announcement(['title' => 'Pengumuman Umum']);
        $bidang = $this->announcement([
            'title' => 'Pengumuman Operasi',
            'department_id' => $ops->id,
        ]);

        $this->assertDatabaseHas('tamu_notifikasis', [
            'user_id' => $opsUser->id,
            'type' => 'pengumuman',
            'source_id' => $umum->id,
        ]);
        $this->assertDatabaseHas('tamu_notifikasis', [
            'user_id' => $pmlUser->id,
            'type' => 'pengumuman',
            'source_id' => $umum->id,
        ]);

        $this->assertDatabaseHas('tamu_notifikasis', [
            'user_id' => $opsUser->id,
            'type' => 'pengumuman',
            'source_id' => $bidang->id,
        ]);
        $this->assertDatabaseMissing('tamu_notifikasis', [
            'user_id' => $pmlUser->id,
            'type' => 'pengumuman',
            'source_id' => $bidang->id,
        ]);
    }

    public function test_link_umum_terkirim_semua_dan_link_khusus_hanya_yang_berhak(): void
    {
        $ops = $this->department('operasi');
        $pml = $this->department('pemeliharaan');

        $prodA = $this->user('Staf Prod A', [
            'department' => 'operasi',
            'department_id' => $ops->id,
            'sub_department' => 'asmen_prod_a',
            'level_jabatan' => 'staf',
        ]);
        $prodB = $this->user('Staf Prod B', [
            'department' => 'operasi',
            'department_id' => $ops->id,
            'sub_department' => 'asmen_prod_b',
            'level_jabatan' => 'staf',
        ]);
        $pmlUser = $this->user('Staf Pemeliharaan', [
            'department' => 'pemeliharaan',
            'department_id' => $pml->id,
            'sub_department' => 'asmen_listrik',
            'level_jabatan' => 'staf',
        ]);

        $umum = WorkLink::create([
            'title' => 'Link Umum Uji',
            'url' => 'https://umum.example.test',
            'category' => 'umum',
            'is_active' => true,
        ]);

        $khusus = WorkLink::create([
            'title' => 'Link Prod A Uji',
            'url' => 'https://prod-a.example.test',
            'category' => 'khusus',
            'department' => 'operasi',
            'sub_department' => 'asmen_prod_a',
            'is_active' => true,
        ]);

        foreach ([$prodA, $prodB, $pmlUser] as $user) {
            $this->assertDatabaseHas('tamu_notifikasis', [
                'user_id' => $user->id,
                'type' => 'link',
                'source_id' => $umum->id,
            ]);
        }

        $this->assertDatabaseHas('tamu_notifikasis', [
            'user_id' => $prodA->id,
            'type' => 'link',
            'source_id' => $khusus->id,
        ]);
        $this->assertDatabaseMissing('tamu_notifikasis', [
            'user_id' => $prodB->id,
            'type' => 'link',
            'source_id' => $khusus->id,
        ]);
        $this->assertDatabaseMissing('tamu_notifikasis', [
            'user_id' => $pmlUser->id,
            'type' => 'link',
            'source_id' => $khusus->id,
        ]);
    }

    public function test_link_khusus_berbasis_hierarki_bidang_master_hanya_ke_cakupan(): void
    {
        $ops = $this->department('operasi');
        $pml = $this->department('pemeliharaan');

        $bidangOps = Bidang::create(['nama' => 'BIDANG OPERASI UJI', 'department_code' => 'operasi']);
        $subA = Bidang::create([
            'nama' => 'SUB BIDANG PRODUKSI A UJI',
            'parent_id' => $bidangOps->id,
            'department_code' => 'operasi',
            'sub_department_code' => 'asmen_prod_a',
        ]);
        $bidangPml = Bidang::create(['nama' => 'BIDANG PEMELIHARAAN UJI', 'department_code' => 'pemeliharaan']);

        $userA = $this->user('Staf A Master', [
            'department' => 'operasi',
            'department_id' => $ops->id,
            'sub_department' => 'asmen_prod_a',
            'level_jabatan' => 'staf',
            'bidang_id' => $subA->id,
        ]);
        // Hanya terikat Master Bidang (tanpa kolom legacy) tetap tidak
        // boleh menerima notifikasi link bidang lain.
        $userB = $this->user('Staf B Master', [
            'level_jabatan' => 'staf',
            'bidang_id' => $bidangPml->id,
        ]);

        $link = WorkLink::create([
            'title' => 'Link Master Operasi Uji',
            'url' => 'https://ops.example.test',
            'category' => 'khusus',
            'bidang_id' => $bidangOps->id,
            'department' => 'operasi',
            'is_active' => true,
        ]);

        $this->assertDatabaseHas('tamu_notifikasis', [
            'user_id' => $userA->id,
            'type' => 'link',
            'source_id' => $link->id,
        ]);
        $this->assertDatabaseMissing('tamu_notifikasis', [
            'user_id' => $userB->id,
            'type' => 'link',
            'source_id' => $link->id,
        ]);
    }

    public function test_dropdown_maksimal_4_dan_baca_semua_tersimpan(): void
    {
        $user = $this->user('Karyawan Dropdown');

        for ($i = 1; $i <= 3; $i++) {
            $this->news(['title' => 'Berita ' . $i]);
        }
        for ($i = 1; $i <= 3; $i++) {
            $this->announcement(['title' => 'Pengumuman ' . $i]);
        }

        $data = app(TamuNotifikasiService::class)->untukUser($user);
        $this->assertCount(4, $data['items']);
        $this->assertSame(6, $data['unread_count']);

        $this->actingAs($user)
            ->postJson(route('karyawan.notifikasi.baca-semua'))
            ->assertOk()
            ->assertJson(['ok' => true, 'unread_count' => 0]);

        $this->assertSame(0, TamuNotifikasi::where('user_id', $user->id)->whereNull('read_at')->count());
    }
}
