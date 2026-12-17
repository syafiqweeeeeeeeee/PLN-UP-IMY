<?php

namespace Tests\Feature;

use App\Models\Announcement;
use App\Models\News;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Portal Karyawan (Employee Portal):
 * - Login karyawan diarahkan ke /karyawan/dashboard.
 * - Karyawan diblokir dari /admin/*.
 * - Halaman portal view-only berjalan (informasi, link, profil).
 * - Data link kerja lengkap (5 umum + 5 per bidang + 5 khusus sub-bidang).
 */
class KaryawanPortalTest extends TestCase
{
    use RefreshDatabase;

    private function karyawanUser(array $attributes = []): User
    {
        $role = Role::firstOrCreate(
            ['name' => 'Karyawan'],
            ['description' => 'Pengguna internal / karyawan', 'status' => true]
        );

        $user = User::factory()->create(array_merge([
            'name' => 'Naufal Adzmi',
            'role' => 'Karyawan',
        ], $attributes));

        $user->role_id = $role->id;
        $user->save();
        $user->roles()->sync([$role->id]);

        return $user;
    }

    /* =========================================================
       AUTENTIKASI & ASESI ROLE
       ========================================================= */

    public function test_karyawan_login_redirects_to_portal(): void
    {
        $user = $this->karyawanUser(['password' => 'password123']);

        $response = $this->post(route('login'), [
            'nid'      => $user->nid,
            'password' => 'password123',
        ]);

        $response->assertRedirect(route('karyawan.dashboard'));
    }

    public function test_admin_login_still_redirects_to_admin_dashboard(): void
    {
        $role = Role::firstOrCreate(
            ['name' => 'Administrator'],
            ['description' => 'Akses penuh sistem', 'status' => true]
        );

        $admin = User::factory()->create(['password' => 'password123']);
        $admin->role_id = $role->id;
        $admin->save();
        $admin->roles()->sync([$role->id]);

        $this->post(route('login'), [
            'nid'      => $admin->nid,
            'password' => 'password123',
        ])->assertRedirect(route('admin.dashboard'));
    }

    public function test_custom_role_with_karyawan_dashboard_lands_on_portal(): void
    {
        $role = Role::create([
            'name'        => 'Operator Portal Uji',
            'description' => 'Role kustom dengan dashboard karyawan',
            'status'      => true,
            'dashboard'   => 'karyawan',
        ]);

        $user = User::factory()->create(['password' => 'password123']);
        $user->role_id = $role->id;
        $user->save();
        $user->roles()->sync([$role->id]);

        $this->post(route('login'), [
            'nid'      => $user->nid,
            'password' => 'password123',
        ])->assertRedirect(route('karyawan.dashboard'));

        // Portal karyawan terbuka untuk role kustom yang memilih dasbor ini.
        $this->actingAs($user)->get(route('karyawan.dashboard'))->assertOk();
    }

    public function test_custom_role_with_admin_dashboard_lands_on_admin_panel(): void
    {
        $role = Role::create([
            'name'        => 'Operator Admin Uji',
            'description' => 'Role kustom dengan dashboard admin',
            'status'      => true,
            'dashboard'   => 'admin',
        ]);

        $user = User::factory()->create(['password' => 'password123']);
        $user->role_id = $role->id;
        $user->save();
        $user->roles()->sync([$role->id]);

        $this->post(route('login'), [
            'nid'      => $user->nid,
            'password' => 'password123',
        ])->assertRedirect(route('admin.dashboard'));
    }

    public function test_karyawan_cannot_access_admin_routes(): void
    {
        $user = $this->karyawanUser();

        // Karyawan diblokir dari /admin/* dan dialihkan balik ke portal
        // (redirect ramah, bukan halaman 403 mentah).
        $this->actingAs($user)
            ->get(route('admin.dashboard'))
            ->assertRedirect(route('karyawan.dashboard'));

        $this->actingAs($user)
            ->get(route('admin.news.index'))
            ->assertRedirect(route('karyawan.dashboard'));
    }

    public function test_non_karyawan_cannot_access_portal(): void
    {
        // Tamu diarahkan ke halaman login (dicek dulu — actingAs
        // di bawah persist untuk sisa test yang sama).
        $this->get(route('karyawan.dashboard'))
            ->assertRedirect(route('login'));

        $plain = User::factory()->create();

        // Pengguna tanpa role karyawan dialihkan ke panel admin.
        $this->actingAs($plain)
            ->get(route('karyawan.dashboard'))
            ->assertRedirect(route('admin.dashboard'));
    }

    /* =========================================================
       HALAMAN PORTAL
       ========================================================= */

    public function test_portal_dashboard_loads_for_karyawan(): void
    {
        $user = $this->karyawanUser(['name' => 'Naufal Adzmi']);

        $this->actingAs($user)
            ->get(route('karyawan.dashboard'))
            ->assertOk()
            ->assertSee('Naufal Adzmi')
            ->assertSee('Portal Karyawan');
    }

    public function test_portal_dashboard_shows_published_information(): void
    {
        $user = $this->karyawanUser();

        News::create([
            'title' => 'Berita Internal Uji', 'slug' => 'berita-internal-uji', 'category' => 'umum',
            'excerpt' => 'Ringkasan berita internal.', 'content' => 'Isi.',
            'is_published' => true, 'published_at' => now(),
        ]);
        Announcement::create([
            'title' => 'Pengumuman Internal Uji', 'slug' => 'pengumuman-internal-uji', 'category' => 'umum',
            'excerpt' => 'Ringkasan pengumuman.', 'content' => 'Isi.',
            'is_published' => true, 'published_at' => now(),
        ]);

        $this->actingAs($user)
            ->get(route('karyawan.dashboard'))
            ->assertOk()
            ->assertSee('Berita Internal Uji')
            ->assertSee('Pengumuman Internal Uji')
            ->assertSee('Baca Selengkapnya');
    }

    public function test_portal_informasi_page_lists_and_opens_detail(): void
    {
        $user = $this->karyawanUser();

        News::create([
            'title' => 'Berita Detail Uji', 'slug' => 'berita-detail-uji', 'category' => 'umum',
            'excerpt' => 'Ringkasan.', 'content' => '<p>Isi lengkap berita.</p>',
            'is_published' => true, 'published_at' => now(),
        ]);
        // Draft tidak boleh muncul
        News::create([
            'title' => 'Berita Draft Uji', 'slug' => 'berita-draft-uji', 'category' => 'umum',
            'excerpt' => 'Ringkasan.', 'is_published' => false,
        ]);

        $this->actingAs($user)->get(route('karyawan.informasi'))
            ->assertOk()
            ->assertSee('Berita Detail Uji')
            ->assertDontSee('Berita Draft Uji');

        $this->actingAs($user)
            ->get(route('karyawan.informasi.detail', ['type' => 'berita', 'slug' => 'berita-detail-uji']))
            ->assertOk()
            ->assertSee('Berita Detail Uji')
            ->assertSee('Isi lengkap berita.');
    }

    public function test_portal_informasi_detail_rejects_draft_and_unknown_type(): void
    {
        $user = $this->karyawanUser();

        News::create([
            'title' => 'Draft Rahasia', 'slug' => 'draft-rahasia', 'category' => 'umum',
            'excerpt' => 'e', 'is_published' => false,
        ]);

        $this->actingAs($user)
            ->get(route('karyawan.informasi.detail', ['type' => 'berita', 'slug' => 'draft-rahasia']))
            ->assertNotFound();

        $this->actingAs($user)
            ->get(route('karyawan.informasi.detail', ['type' => 'tidak-ada', 'slug' => 'apa-saja']))
            ->assertNotFound();
    }

    public function test_portal_link_page_shows_umum_links_for_user_without_hierarchy(): void
    {
        // Akun tanpa data hierarki (level/bidang kosong) → hanya link Akses Umum.
        $user = $this->karyawanUser();

        $this->actingAs($user)->get(route('karyawan.link'))
            ->assertOk()
            ->assertSee('Web Email PLN')
            ->assertSee('Portal SDM')
            ->assertSee('E-Office')
            ->assertSee('Presensi Online')
            ->assertSee('E-Learning')
            ->assertDontSee('SCADA Monitoring')
            ->assertDontSee('CMMS Pemeliharaan')
            // Tombol buka website target _blank
            ->assertSee('target="_blank"', false);
    }

    public function test_portal_link_page_shows_master_bidang_links_for_user_without_legacy_sub_department(): void
    {
        $induk = \App\Models\Bidang::create([
            'nama' => 'BIDANG ENJINIRING',
            'department_code' => 'engineering',
        ]);
        $sub = \App\Models\Bidang::create([
            'nama' => 'SUB BIDANG SYSTEM OWNER',
            'parent_id' => $induk->id,
            'department_code' => 'engineering',
        ]);

        \App\Models\WorkLink::create([
            'title' => 'Link Enjiniring',
            'url' => 'https://enj.co.id',
            'category' => 'khusus',
            'bidang_id' => $induk->id,
            'is_active' => true,
        ]);
        \App\Models\WorkLink::create([
            'title' => 'Link System Owner',
            'url' => 'https://so.co.id',
            'category' => 'khusus',
            'bidang_id' => $sub->id,
            'is_active' => true,
        ]);

        // Akun terikat Master Bidang tetapi kolom legacy sub_department kosong.
        $user = $this->karyawanUser([
            'level_jabatan' => 'asisten_manager',
            'department' => 'engineering',
            'sub_department' => null,
            'bidang_id' => $sub->id,
        ]);

        $this->actingAs($user)->get(route('karyawan.link'))
            ->assertOk()
            ->assertSee('Link Enjiniring')
            ->assertSee('Link System Owner')
            ->assertSee('SYSTEM OWNER')
            ->assertSee('Akses Semua Link')
            ->assertSee('data-filter="engineering:bidang-' . $sub->id . '"', false)
            ->assertDontSee('Link terkunci pada sub-bidang Anda')
            ->assertDontSee('Kumpulan tautan aplikasi dan web internal')
            ->assertSee('var DEFAULT = "umum";', false);
    }

    /* =========================================================
       HIRARKI ORGANISASI — FILTERING KONTEN PORTAL
       ========================================================= */

    public function test_senior_manager_sees_all_links_and_full_filters(): void
    {
        $user = $this->karyawanUser([
            'level_jabatan' => 'senior_manager',
            'role'          => 'Karyawan',
        ]);

        $this->actingAs($user)->get(route('karyawan.link'))
            ->assertOk()
            // Semua 15 link
            ->assertSee('SCADA Monitoring')
            ->assertSee('CMMS Pemeliharaan')
            ->assertSee('SI-FIN Keuangan')
            ->assertSee('E-K3 Safety')
            ->assertSee('SIM Administrasi')
            ->assertSee('Dashboard Kontrol Pembangkit')
            ->assertSee('Logbook Operator Shift')
            // Filter Bidang Utama (global)
            ->assertSee('Semua Bidang')
            ->assertSee('>Operasi<', false)
            ->assertSee('>Pemeliharaan<', false)
            ->assertSee('>Lingkungan<', false);
    }

    public function test_manager_bidang_sees_department_links_and_umum_only(): void
    {
        $user = $this->karyawanUser([
            'level_jabatan' => 'manager_bidang',
            'department'    => 'operasi',
        ]);

        $this->actingAs($user)->get(route('karyawan.link'))
            ->assertOk()
            // Link umum + link Bidang Operasi + khusus sub-bidang naungan
            ->assertSee('Web Email PLN')
            ->assertSee('SCADA Monitoring')
            ->assertSee('Dashboard Kontrol Pembangkit')
            ->assertSee('Logbook Operator Shift')
            // Link bidang lain disembunyikan
            ->assertDontSee('CMMS Pemeliharaan')
            ->assertDontSee('E-K3 Safety')
            // Filter "Semua Sub-Bidang" + tab sub pendek
            ->assertSee('Semua Sub-Bidang')
            ->assertSee('>Prod A<', false)
            ->assertSee('Kimia &amp; Lab', false);
    }    public function test_staf_spv_locked_to_own_sub_department(): void
    {
        $user = $this->karyawanUser([
            'level_jabatan'  => 'staf_spv',
            'department'     => 'operasi',
            'sub_department' => 'asmen_prod_a',
        ]);

        $response = $this->actingAs($user)->get(route('karyawan.link'));

        $response->assertOk()
            // TEPAT 10 link: 5 Umum + 5 Khusus Prod A (tanpa SCADA)
            ->assertSee('Web Email PLN')
            ->assertSee('E-Learning')
            ->assertSee('Dashboard Kontrol Pembangkit')
            ->assertSee('Logbook Operator Shift')
            // Badge sub-bidang "Prod A" (tampil PROD A via CSS uppercase)
            ->assertSee('Prod A')
            // Link level bidang & sub-bidang lain disembunyikan
            ->assertDontSee('SCADA Monitoring')
            ->assertDontSee('CMMS Pemeliharaan')
            ->assertDontSee('E-K3 Safety')
            // Indikator terkunci pada sub-bidang sendiri
            ->assertSee('terkunci');
    }

    public function test_staf_spv_sees_exactly_ten_links(): void
    {
        $user = $this->karyawanUser([
            'level_jabatan'  => 'staf_spv',
            'department'     => 'operasi',
            'sub_department' => 'asmen_prod_a',
        ]);

        $links = \App\Services\PortalContentService::workLinksFor($user);

        $this->assertCount(10, $links);
        $this->assertSame(5, collect($links)->where('category', 'umum')->count());
        $this->assertSame(5, collect($links)->where('sub_department', '!==', null)->count());
    }

    public function test_work_link_total_matches_access_level(): void
    {
        // Staf/Asmen: 5 Umum + 5 Khusus = 10.
        $staf = $this->karyawanUser([
            'level_jabatan'  => 'staf_spv',
            'department'     => 'operasi',
            'sub_department' => 'asmen_prod_a',
        ]);
        $this->assertSame(10, \App\Services\PortalContentService::workLinkTotalFor($staf));

        // Senior Manager: total akumulasi seluruh link terdaftar.
        $senior = $this->karyawanUser(['level_jabatan' => 'senior_manager']);
        $this->assertSame(
            count(\App\Services\PortalContentService::workLinks()),
            \App\Services\PortalContentService::workLinkTotalFor($senior)
        );

        // Manager Bidang Operasi: 5 umum + 1 SCADA + 5 khusus = 11.
        $manager = $this->karyawanUser([
            'level_jabatan' => 'manager_bidang',
            'department'    => 'operasi',
        ]);
        $this->assertSame(11, \App\Services\PortalContentService::workLinkTotalFor($manager));
    }

    public function test_administrator_sees_all_links_on_portal(): void
    {
        $user = $this->karyawanUser(['level_jabatan' => 'administrator']);

        $this->actingAs($user)->get(route('karyawan.link'))
            ->assertOk()
            ->assertSee('SCADA Monitoring')
            ->assertSee('SIM Administrasi')
            ->assertSee('Dashboard Kontrol Pembangkit')
            // Filter Bidang Utama tersedia
            ->assertSee('Semua Bidang')
            ->assertSee('>Engineering<', false);
    }

    public function test_header_shows_dynamic_jabatan_with_department(): void
    {
        // Label Sub-Bidang kini murni nama bidang (tanpa prefix jabatan).
        // Level legacy gabungan 'staf_spv' tidak dijadikan prefix —
        // tampil "<Sub-Bidang> (<Bidang>)".
        $user = $this->karyawanUser([
            'level_jabatan' => 'staf_spv',
            'department'    => 'operasi',
            'sub_department' => 'asmen_prod_a',
        ]);

        $this->actingAs($user)->get(route('karyawan.dashboard'))
            ->assertOk()
            ->assertSee('Prod A (Operasi)');

        // Manager Bidang: "Manager Bidang (Operasi)"
        $manager = $this->karyawanUser([
            'level_jabatan' => 'manager_bidang',
            'department'    => 'operasi',
        ]);

        $this->actingAs($manager)->get(route('karyawan.dashboard'))
            ->assertOk()
            ->assertSee('Manager Bidang (Operasi)');
    }

    public function test_portal_link_data_has_five_umum_five_bidang_and_five_khusus(): void
    {
        $links = \App\Services\PortalContentService::workLinks();

        $this->assertCount(15, $links);
        $this->assertSame(5, collect($links)->where('category', 'umum')->count());
        $this->assertSame(5, collect($links)->where('category', '!=', 'umum')->where('sub_department', '===', null)->count());
        $this->assertSame(5, collect($links)->where('sub_department', '!==', null)->count());

        // 5 link umum sesuai daftar: Presensi, Webmail, E-Office, Portal SDM, E-Learning.
        $umumNames = collect($links)->where('category', 'umum')->pluck('name')->all();
        $this->assertEqualsCanonicalizing([
            'Web Email PLN', 'Portal SDM', 'E-Office', 'Presensi Online', 'E-Learning',
        ], $umumNames);
    }

    public function test_dashboard_stat_counts_umum_and_own_sub_bidang_links(): void
    {
        // Asisten Manager Prod A: TEPAT 10 link aksesnya (5 Umum + 5 Khusus).
        $user = $this->karyawanUser([
            'level_jabatan'  => 'staf_spv',
            'department'     => 'operasi',
            'sub_department' => 'asmen_prod_a',
        ]);

        $this->assertSame(10, \App\Services\PortalContentService::workLinkTotalFor($user));

        $this->actingAs($user)->get(route('karyawan.dashboard'))
            ->assertOk()
            ->assertSee('kry-stat-value">10<', false)
            // SCADA (level bidang) tidak lagi di dashboard staf
            ->assertDontSee('SCADA Monitoring');
    }

    public function test_dashboard_shows_own_sub_bidang_links_with_badge(): void
    {
        $user = $this->karyawanUser([
            'level_jabatan'  => 'staf_spv',
            'department'     => 'operasi',
            'sub_department' => 'asmen_prod_a',
        ]);

        $this->actingAs($user)->get(route('karyawan.dashboard'))
            ->assertOk()
            // Link khusus bagian user muncul di dashboard utama
            ->assertSee('Dashboard Kontrol Pembangkit')
            ->assertSee('Logbook Operator Shift')
            // Badge toska berlabel sub-bidang + badge Umum tetap ada
            ->assertSee('kry-badge-khusus', false)
            ->assertSee('kry-badge-umum', false)
            // Urutan seimbang: Umum dan Khusus berselang-seling
            // (Umum, Prod A, Umum, Prod A) di halaman awal.
            ->assertSeeInOrder([
                'Web Email PLN',
                'Dashboard Kontrol Pembangkit',
                'Portal SDM',
                'Logbook Operator Shift',
            ]);
    }

    /* =========================================================
       PROFIL
       ========================================================= */

    public function test_karyawan_can_view_and_update_own_profile(): void
    {
        $user = $this->karyawanUser(['name' => 'Naufal Adzmi']);

        $this->actingAs($user)->get(route('karyawan.profil'))
            ->assertOk()
            ->assertSee('Naufal Adzmi')
            ->assertSee('Informasi Akun')
            ->assertDontSee('Pengaturan Akun')
            ->assertSee('Ganti Kata Sandi')
            ->assertSee('id="passwordModal"', false)
            ->assertSee('data-close-password', false)
            ->assertDontSee('data-open-on-load="1"', false);

        $this->actingAs($user)->put(route('karyawan.profil.update'), [
            'name'   => 'Naufal Adzmi Update',
            'no_hp'  => '081234567890',
            'alamat' => 'Indramayu, Jawa Barat',
        ])->assertRedirect(route('karyawan.profil'))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('users', [
            'id'     => $user->id,
            'name'   => 'Naufal Adzmi Update',
            'no_hp'  => '081234567890',
        ]);
    }

    public function test_karyawan_can_change_password_with_current_password(): void
    {
        $user = $this->karyawanUser(['password' => 'passwordlama']);

        $this->actingAs($user)->put(route('karyawan.profil.update'), [
            'name'             => 'Naufal Adzmi',
            'no_hp'            => '081234567890',
            'alamat'           => 'Indramayu, Jawa Barat',
            'current_password' => 'passwordlama',
            'password'         => 'passwordbaru99',
            'password_confirmation' => 'passwordbaru99',
        ])->assertRedirect(route('karyawan.profil'))
            ->assertSessionHas('success');

        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('passwordbaru99', $user->fresh()->password));
    }

    public function test_karyawan_password_change_requires_correct_current_password(): void
    {
        $user = $this->karyawanUser(['password' => 'passwordlama']);

        $this->actingAs($user)->put(route('karyawan.profil.update'), [
            'name'             => 'Naufal Adzmi',
            'no_hp'            => '081234567890',
            'alamat'           => 'Indramayu, Jawa Barat',
            'current_password' => 'salah total',
            'password'         => 'passwordbaru99',
            'password_confirmation' => 'passwordbaru99',
        ])->assertSessionHasErrors('current_password');

        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('passwordlama', $user->fresh()->password));
    }

    public function test_modal_kata_sandi_terbuka_otomatis_saat_error_validasi(): void
    {
        $user = $this->karyawanUser(['password' => 'passwordlama']);

        $this->actingAs($user)
            ->from(route('karyawan.profil'))
            ->followingRedirects()
            ->put(route('karyawan.profil.update'), [
                'name'             => 'Naufal Adzmi',
                'no_hp'            => '081234567890',
                'alamat'           => 'Indramayu, Jawa Barat',
                'current_password' => 'salah total',
                'password'         => 'passwordbaru99',
                'password_confirmation' => 'passwordbaru99',
            ])
            ->assertOk()
            ->assertSee('data-open-on-load="1"', false)
            ->assertSee('Password saat ini tidak sesuai.');
    }

    /* =========================================================
       ADMIN TETAP PUNYA AKSES PENUH
       ========================================================= */

    public function test_admin_still_access_admin_dashboard(): void
    {
        $admin = $this->userWithPermissions(['dashboard.view']);

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk();
    }

    /* =========================================================
       OTORISASI BERITA KARYAWAN (CWE-862 / defense-in-depth)
       ========================================================= */

    public function test_karyawan_tanpa_permission_news_create_tidak_bisa_membuat_berita(): void
    {
        $user = $this->karyawanUser();

        $this->actingAs($user)
            ->get(route('karyawan.news.create'))
            ->assertForbidden();

        $this->actingAs($user)
            ->post(route('karyawan.news.store'), [
                'title'   => 'Berita Terlarang',
                'category' => 'umum',
                'excerpt' => 'Ringkasan.',
            ])
            ->assertForbidden();

        $this->assertDatabaseMissing('news', ['title' => 'Berita Terlarang']);
    }

    public function test_gate_news_create_tetap_menolak_tanpa_middleware_route(): void
    {
        $user = $this->karyawanUser();
        $this->actingAs($user);

        try {
            app(\App\Http\Controllers\Karyawan\NewsController::class)->create();
            $this->fail('create() seharusnya menolak akun tanpa permission news.create.');
        } catch (\Illuminate\Auth\Access\AuthorizationException) {
            $this->assertTrue(true);
        }

        try {
            app(\App\Http\Controllers\Karyawan\NewsController::class)->store(
                \Illuminate\Http\Request::create('/karyawan/berita', 'POST')
            );
            $this->fail('store() seharusnya menolak akun tanpa permission news.create.');
        } catch (\Illuminate\Auth\Access\AuthorizationException) {
            $this->assertTrue(true);
        }
    }

    public function test_karyawan_dengan_permission_news_create_bisa_akses_dan_menyimpan_berita(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');

        $user = $this->karyawanUser();
        $permission = \App\Models\Permission::firstOrCreate(
            ['name' => 'news.create'],
            ['display_name' => 'Buat Berita', 'module' => 'Berita']
        );
        $user->roles()->first()->permissions()->attach($permission->id);
        $user->refresh();
        \App\Models\User::flushPermissionStateCache();

        $this->actingAs($user)
            ->get(route('karyawan.news.create'))
            ->assertOk();

        $this->actingAs($user)
            ->post(route('karyawan.news.store'), [
                'title'    => 'Berita Karyawan Baru',
                'category' => 'umum',
                'excerpt'  => 'Ringkasan berita.',
                'content'  => 'Isi berita.',
                'image'    => \Illuminate\Http\Testing\File::image('berita.png'),
            ])
            ->assertRedirect(route('karyawan.news.index'));

        $this->assertDatabaseHas('news', ['title' => 'Berita Karyawan Baru']);
    }
}
