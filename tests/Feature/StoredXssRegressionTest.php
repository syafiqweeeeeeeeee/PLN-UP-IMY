<?php

namespace Tests\Feature;

use App\Models\Bidang;
use App\Models\Karyawan;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Tamu;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * REGRESI STORED XSS — mengunci perbaikan temuan audit:
 *  - F-01 jadwal tamu: field data tamu di-escape + URL difilter sebelum innerHTML
 *  - F-02 modal detail tamu (admin & portal karyawan): tautan dokumen dibuat
 *         lewat DOM API + addEventListener, tanpa onclick string interpolation
 *  - F-03 pratinjau pemetaan data karyawan & master bidang: nama/kode di-escape
 *  - F-06 daftar role: nama role tidak lagi disisipkan ke atribut onclick,
 *         dan validasi nama role memakai allowlist karakter ketat
 */
class StoredXssRegressionTest extends TestCase
{
    use RefreshDatabase;

    /* =========================================================
       HELPERS
       ========================================================= */

    private function karyawanWithTamuView(): User
    {
        $role = Role::firstOrCreate(
            ['name' => 'Karyawan'],
            ['description' => 'Pengguna internal / karyawan', 'status' => true]
        );

        $perm = Permission::firstOrCreate(
            ['name' => 'tamu.view'],
            ['display_name' => 'Lihat Data Tamu', 'module' => 'Guest Book']
        );
        $role->permissions()->syncWithoutDetaching([$perm->id]);

        $user = User::factory()->create(['name' => 'Karyawan Uji XSS', 'role' => 'Karyawan']);
        $user->role_id = $role->id;
        $user->save();
        $user->roles()->syncWithoutDetaching([$role->id]);

        return $user;
    }

    private function tamuWithPayload(array $overrides = []): Tamu
    {
        return Tamu::forceCreate(array_merge([
            'nik'               => '3201123456780777',
            'nama'              => '<img src=x onerror=alert(1)>',
            'instansi'          => '<svg/onload=alert(1)>',
            'no_hp'             => '081234567890',
            'email'             => 'tamu@example.test',
            'dokumen_zip'       => 'dokumen/uji.zip',
            'tujuan_ditemui'    => '"><script>alert(1)</script>',
            'jabatan_ditemui'   => '<b onmouseover=alert(1)>x</b>',
            'orang_ditemui'     => "');alert(1);//",
            'jumlah_tamu'       => 1,
            'tanggal_kunjungan' => now()->setTime(9, 0),
            'keperluan'         => '<img src=x onerror=alert(2)>',
        ], $overrides));
    }

    /* =========================================================
       F-01 — JADWAL TAMU (admin)
       ========================================================= */

    public function test_jadwal_tamu_meng_escape_data_tamu_sebelum_dirender_ke_html(): void
    {
        $admin = $this->userWithPermissions(['tamu.view']);
        $this->tamuWithPayload();

        $response = $this->actingAs($admin)->get(route('admin.tamu.jadwal'));

        $response->assertOk()
            // Payload di dalam @json di-encode sebagai unicode — bukan tag mentah.
            ->assertDontSee('<img src=x onerror=alert(1)>', false)
            ->assertSee('\u003Cimg src=x onerror=alert(1)\u003E', false)
            // Semua field dinamis di-escape sebelum masuk innerHTML.
            ->assertSee('function escHtml(', false)
            ->assertSee('function safeUrl(', false)
            ->assertSee('escHtml(item.nama)', false)
            ->assertSee('escHtml(item.instansi)', false)
            ->assertSee('escHtml(item.keperluan)', false)
            ->assertSee('escHtml(waUrl)', false)
            ->assertSee('escHtml(dokUrl)', false)
            ->assertSee('safeUrl(item.wa_url)', false)
            ->assertSee('safeUrl(item.dokumen)', false)
            // Tidak ada lagi konkatenasi field mentah ke string HTML.
            ->assertDontSee("' + item.nama + '", false)
            ->assertDontSee("' + item.wa_url + '", false)
            ->assertDontSee("' + item.keperluan + '", false)
            ->assertDontSee("' + item.status + '", false);
    }

    /* =========================================================
       F-02 — MODAL DETAIL TAMU (admin & portal karyawan)
       ========================================================= */

    public function test_modal_detail_admin_tamu_tidak_menyisipkan_atribut_onclick_dari_data_tamu(): void
    {
        $admin = $this->userWithPermissions(['tamu.view']);
        $this->tamuWithPayload();

        $this->actingAs($admin)->get(route('admin.tamu.index'))
            ->assertOk()
            ->assertSee('data-role="dokumen"', false)
            ->assertSee("document.createElement('a')", false)
            ->assertSee("docLink.addEventListener('click'", false)
            ->assertDontSee('namaSafe', false)
            // Tombol tabel memakai data-* (di-escape Blade) + this.dataset,
            // bukan interpolasi string data tamu ke dalam onclick.
            ->assertSee('data-dokumen-url=', false)
            ->assertSee('this.dataset.dokumenUrl', false)
            ->assertDontSee("openDokumenModal('", false);
    }

    public function test_modal_detail_tamu_portal_karyawan_aman_dari_xss(): void
    {
        $user = $this->karyawanWithTamuView();
        $this->tamuWithPayload([
            'orang_ditemui'         => $user->name,
            'orang_ditemui_user_id' => $user->id,
        ]);

        $this->actingAs($user)->get(route('karyawan.tamu.index'))
            ->assertOk()
            ->assertSee("docLink.addEventListener('click'", false)
            // Escaping lengkap & < > " ' — bukan hanya '<'.
            ->assertSee(".replace(/&/g, '&amp;')", false)
            ->assertSee(".replace(/'/g, '&#39;')", false)
            ->assertDontSee('namaSafe', false)
            ->assertSee('data-dokumen-url=', false)
            ->assertSee('this.dataset.dokumenUrl', false)
            ->assertDontSee("openDokumenModal('", false);
    }

    /* =========================================================
       F-03 — PRATINJAU PEMETAAN (data karyawan & master bidang)
       ========================================================= */

    public function test_pratinjau_pemetaan_data_karyawan_meng_escape_nama_bidang(): void
    {
        $admin = $this->userWithPermissions(['karyawan_data.view', 'karyawan_data.edit']);

        Karyawan::create([
            'nid'     => '999001',
            'nama'    => 'Karyawan Uji',
            'bidang'  => '<img src=x onerror=alert(1)>',
            'jabatan' => '<svg/onload=alert(1)>',
        ]);

        $this->actingAs($admin)->get(route('admin.karyawan_data.index'))
            ->assertOk()
            ->assertSee('escHtml(row.nama)', false)
            ->assertSee('escHtml(row.jumlah)', false)
            ->assertSee('escHtml(label)', false)
            ->assertDontSee("row.nama + ' ('", false)
            ->assertDontSee("<b>' + value + '</b>", false);
    }

    public function test_pratinjau_pemetaan_kode_legacy_meng_escape_nama_dan_kode(): void
    {
        $admin = $this->userWithPermissions(['master_bidang.view', 'master_bidang.edit']);

        Bidang::create([
            'nama'                => '<img src=x onerror=alert(1)>',
            'department_code'     => '<svg/onload=alert(1)>',
            'sub_department_code' => '<script>alert(1)</script>',
        ]);

        $this->actingAs($admin)->get(route('admin.master_bidang.index'))
            ->assertOk()
            ->assertSee('escHtml(row.nama)', false)
            ->assertSee('escHtml(row.department_code)', false)
            ->assertSee('escHtml(row.sub_department_code)', false)
            ->assertSee('data.no_code.map(escHtml)', false)
            ->assertDontSee("' + row.nama + '", false)
            ->assertDontSee("'bidang=' + row.department_code", false);
    }

    /* =========================================================
       F-06 — DAFTAR ROLE & VALIDASI NAMA ROLE
       ========================================================= */

    public function test_tombol_role_tidak_menyisipkan_nama_role_ke_atribut_onclick(): void
    {
        $admin = $this->userWithPermissions(['roles.view', 'roles.edit', 'roles.delete']);

        $role = Role::create([
            'name'        => "Uji' onmouseover='alert(1)",
            'description' => 'XSS uji',
            'status'      => true,
        ]);

        $response = $this->actingAs($admin)->get(route('admin.roles.index'));

        $response->assertOk()
            ->assertSee('data-role-name="Uji&#039; onmouseover=&#039;alert(1)"', false)
            ->assertSee('this.dataset.roleName', false)
            ->assertDontSee("Uji' onmouseover='alert(1)", false)
            ->assertDontSee("toggleRoleStatus({$role->id}, '", false)
            ->assertDontSee("openRoleDeleteModal({$role->id}, '", false);
    }

    public function test_validasi_nama_role_menolak_karakter_xss_dan_simbol_terlarang(): void
    {
        $admin = $this->userWithPermissions(['roles.view', 'roles.create']);

        foreach ([
            'Role <script>alert(1)</script>',
            'Role@#$%^<>',
            "Role' onmouseover='alert(1)",
        ] as $name) {
            $this->actingAs($admin)
                ->post(route('admin.roles.store'), [
                    'name'        => $name,
                    'description' => 'uji',
                    'status'      => 'active',
                ])
                ->assertSessionHasErrors('name');
        }

        $this->actingAs($admin)
            ->post(route('admin.roles.store'), [
                'name'        => 'Operator (Shift-1)',
                'description' => 'nama valid',
                'status'      => 'active',
            ])
            ->assertRedirect(route('admin.roles.index'))
            ->assertSessionHas('success', 'Role berhasil dibuat.');
    }

    public function test_validasi_nama_role_saat_update_menolak_karakter_berbahaya(): void
    {
        $admin = $this->userWithPermissions(['roles.view', 'roles.edit']);
        $role = Role::create(['name' => 'Role Update Uji', 'status' => true]);

        $this->actingAs($admin)
            ->put(route('admin.roles.update', $role), [
                'name'        => 'Role <b>x</b>',
                'description' => 'uji',
                'status'      => 'active',
            ])
            ->assertSessionHasErrors('name');

        $this->assertSame('Role Update Uji', $role->fresh()->name);
    }
}
