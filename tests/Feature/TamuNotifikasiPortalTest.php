<?php

namespace Tests\Feature;

use App\Models\Bidang;
use App\Models\Role;
use App\Models\Tamu;
use App\Models\TamuNotifikasi;
use App\Models\User;
use App\Services\TamuNotifikasiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * NOTIFIKASI KUNJUNGAN TAMU — Portal Karyawan
 *
 * - Notifikasi dibuat otomatis saat data tamu baru dicatat dan tamu
 *   menunjuk akun karyawan (relasi, nama, atau unit tujuan).
 * - Lonceng header menampilkan badge unread + dropdown daftar tamu.
 * - Aksi baca satu / baca semua dibatasi kepemilikan akun.
 */
class TamuNotifikasiPortalTest extends TestCase
{
    use RefreshDatabase;

    private function karyawanUser(string $name = 'ABDI ROBBI IKHSAN', array $attributes = []): User
    {
        $role = Role::firstOrCreate(
            ['name' => 'Karyawan'],
            ['description' => 'Pengguna internal / karyawan', 'status' => true]
        );

        $user = User::factory()->create(array_merge(['name' => $name, 'role' => 'Karyawan'], $attributes));
        $user->role_id = $role->id;
        $user->save();
        $user->roles()->sync([$role->id]);

        return $user;
    }

    private function tamu(array $overrides = []): Tamu
    {
        $data = array_merge([
            'nik' => '3201123456780001',
            'nama' => 'Budi Santoso',
            'instansi' => 'PT Mitra Uji',
            'no_hp' => '081234567890',
            'tujuan_ditemui' => 'SUB BIDANG LISTRIK',
            'jabatan_ditemui' => 'JUNIOR ENJINIR LISTRIK',
            'orang_ditemui' => 'ABDI ROBBI IKHSAN',
            'jumlah_tamu' => 1,
            'tanggal_kunjungan' => now()->addDay(),
            'keperluan' => 'Koordinasi pekerjaan.',
        ], $overrides);

        if (! array_key_exists('orang_ditemui_user_id', $data)) {
            $data['orang_ditemui_user_id'] = Tamu::resolveOrangDitemuiUserId(
                $data['orang_ditemui'] ?? null
            );
        }

        return Tamu::forceCreate($data);
    }

    public function test_notifikasi_dibuat_untuk_karyawan_yang_dituju_lewat_nama(): void
    {
        $user = $this->karyawanUser();
        $tamu = $this->tamu();

        $this->assertDatabaseHas('tamu_notifikasis', [
            'user_id' => $user->id,
            'tamu_id' => $tamu->id,
            'read_at' => null,
        ]);
    }

    public function test_notifikasi_dibuat_lewat_relasi_orang_ditemui_user_id(): void
    {
        $user = $this->karyawanUser();

        $tamu = $this->tamu([
            'orang_ditemui' => 'Nama Teks Tidak Cocok',
            'orang_ditemui_user_id' => $user->id,
        ]);

        $this->assertDatabaseHas('tamu_notifikasis', [
            'user_id' => $user->id,
            'tamu_id' => $tamu->id,
        ]);
    }

    public function test_notifikasi_dibuat_lewat_kecocokan_unit_tujuan(): void
    {
        $bidang = Bidang::create(['nama' => 'BIDANG UJI NOTIFIKASI']);
        $user = $this->karyawanUser('Karyawan Unit Uji', ['bidang_id' => $bidang->id]);

        $tamu = $this->tamu([
            'orang_ditemui' => 'Orang Yang Tidak Terdaftar',
            'tujuan_ditemui' => 'BIDANG UJI NOTIFIKASI',
        ]);

        $this->assertDatabaseHas('tamu_notifikasis', [
            'user_id' => $user->id,
            'tamu_id' => $tamu->id,
        ]);
    }

    public function test_tidak_ada_notifikasi_bila_tidak_ada_akun_cocok(): void
    {
        $this->tamu([
            'orang_ditemui' => 'Orang Yang Tidak Terdaftar',
            'tujuan_ditemui' => 'UNIT TANPA AKUN',
        ]);

        $this->assertSame(0, TamuNotifikasi::query()->count());
    }

    public function test_lonceng_dan_badge_tampil_di_header_portal(): void
    {
        $user = $this->karyawanUser();
        $this->tamu();

        $response = $this->actingAs($user)->get(route('karyawan.dashboard'));

        $response->assertOk()
            ->assertSee('kryNotifBtn', false)
            ->assertSee('kryNotifBadge', false)
            ->assertSee('Notifikasi')
            ->assertSee('Tandai semua dibaca')
            ->assertSee('Lihat semua kunjungan')
            // Isi dropdown: nama tamu, instansi, keperluan, waktu.
            ->assertSee('Budi Santoso')
            ->assertSee('PT Mitra Uji')
            ->assertSee('Koordinasi pekerjaan.')
            ->assertSee(route('karyawan.kunjungan-tamu'), false);

        $this->assertSame(1, app(TamuNotifikasiService::class)
            ->untukUser($user)['unread_count']);
    }

    public function test_badge_menghitung_hanya_notifikasi_belum_dibaca(): void
    {
        $user = $this->karyawanUser();
        $this->tamu();
        $this->tamu(['nik' => '3201123456780002', 'nama' => 'Tamu Kedua']);

        TamuNotifikasi::query()->first()->tandaiDibaca();

        $this->actingAs($user)->get(route('karyawan.dashboard'))->assertOk();

        $this->assertSame(1, app(TamuNotifikasiService::class)
            ->untukUser($user)['unread_count']);
    }

    public function test_mark_as_read_menandai_notifikasi_milik_sendiri(): void
    {
        $user = $this->karyawanUser();
        $this->tamu();

        $notifikasi = TamuNotifikasi::query()->firstOrFail();

        $this->actingAs($user)
            ->post(route('karyawan.notifikasi.baca', $notifikasi))
            ->assertRedirect(route('karyawan.kunjungan-tamu'));

        $this->assertNotNull($notifikasi->fresh()->read_at);
        $this->assertSame(0, TamuNotifikasi::query()->belumDibaca()->count());
    }

    public function test_mark_as_read_ajax_mengembalikan_unread_count(): void
    {
        $user = $this->karyawanUser();
        $this->tamu();

        $notifikasi = TamuNotifikasi::query()->firstOrFail();

        $this->actingAs($user)
            ->postJson(route('karyawan.notifikasi.baca', $notifikasi))
            ->assertOk()
            ->assertJson(['ok' => true, 'unread_count' => 0]);
    }

    public function test_tidak_bisa_menandai_notifikasi_orang_lain(): void
    {
        $pemilik = $this->karyawanUser('PEMILIK NOTIFIKASI');
        $this->karyawanUser('KARYAWAN LAIN');

        $this->tamu(['orang_ditemui' => 'PEMILIK NOTIFIKASI']);
        $notifikasi = TamuNotifikasi::query()->firstOrFail();

        $this->actingAs(User::where('name', 'KARYAWAN LAIN')->firstOrFail())
            ->post(route('karyawan.notifikasi.baca', $notifikasi))
            ->assertNotFound();

        $this->assertNull($notifikasi->fresh()->read_at);
        $this->assertSame($pemilik->id, $notifikasi->user_id);
    }

    public function test_mark_all_as_read_menandai_semua_notifikasi(): void
    {
        $user = $this->karyawanUser();
        $this->tamu();
        $this->tamu(['nik' => '3201123456780002', 'nama' => 'Tamu Kedua']);

        $this->assertSame(2, TamuNotifikasi::query()->belumDibaca()->count());

        $this->actingAs($user)
            ->postJson(route('karyawan.notifikasi.baca-semua'))
            ->assertOk()
            ->assertJson(['ok' => true, 'unread_count' => 0]);

        $this->assertSame(0, TamuNotifikasi::query()->belumDibaca()->count());
    }

    public function test_endpoint_json_mengembalikan_daftar_notifikasi(): void
    {
        $user = $this->karyawanUser();
        $this->tamu();

        $this->actingAs($user)
            ->getJson(route('karyawan.notifikasi.index'))
            ->assertOk()
            ->assertJsonPath('unread_count', 1)
            ->assertJsonPath('items.0.nama', 'Budi Santoso')
            ->assertJsonPath('items.0.instansi', 'PT Mitra Uji')
            ->assertJsonPath('items.0.unread', true)
            ->assertJsonPath('items.0.url', route('karyawan.kunjungan-tamu'));
    }

    public function test_service_tetap_aman_bila_tabel_notifikasi_belum_ada(): void
    {
        $user = $this->karyawanUser();
        $this->tamu();

        // Simulasi lingkungan yang belum menjalankan migrasi.
        \Illuminate\Support\Facades\Schema::shouldReceive('hasTable')
            ->with('tamu_notifikasis')
            ->andReturn(false);

        $service = app(\App\Services\TamuNotifikasiService::class);

        $this->assertSame(0, $service->jumlahBelumDibaca($user));
        $this->assertSame(
            ['items' => [], 'unread_count' => 0],
            $service->untukUser($user)
        );
    }

    public function test_service_tetap_aman_bila_kolom_migrasi_notifikasi_belum_ada(): void
    {
        $user = $this->karyawanUser();
        $this->tamu();

        // Tabel lama (sebelum migrasi 2026_12_16) belum punya kolom type.
        \Illuminate\Support\Facades\Schema::shouldReceive('hasTable')
            ->with('tamu_notifikasis')
            ->andReturn(true);
        \Illuminate\Support\Facades\Schema::shouldReceive('hasColumn')
            ->with('tamu_notifikasis', 'type')
            ->andReturn(false);

        $service = app(\App\Services\TamuNotifikasiService::class);

        $this->assertSame(0, $service->jumlahBelumDibaca($user));
        $this->assertSame(
            ['items' => [], 'unread_count' => 0],
            $service->untukUser($user)
        );
    }

    public function test_dropdown_karyawan_maksimal_4_item_terbaru(): void
    {
        $user = $this->karyawanUser();

        for ($i = 1; $i <= 6; $i++) {
            $this->tamu([
                'nik' => '32011234567800' . str_pad((string) $i, 2, '0', STR_PAD_LEFT),
                'nama' => 'Tamu Portal ' . $i,
            ]);
        }

        $data = app(TamuNotifikasiService::class)->untukUser($user);

        $this->assertCount(4, $data['items']);
        $this->assertSame('Tamu Portal 6', $data['items'][0]['nama']);
    }

    public function test_notifikasi_karyawan_sudah_dibaca_lebih_dari_7_hari_tidak_ditampilkan(): void
    {
        $user = $this->karyawanUser();
        $this->tamu(['nama' => 'Tamu Lama Dibaca']);
        $this->tamu(['nik' => '3201123456780009', 'nama' => 'Tamu Baru']);

        $lama = TamuNotifikasi::query()
            ->whereHas('tamu', fn ($q) => $q->where('nama', 'Tamu Lama Dibaca'))
            ->firstOrFail();
        $lama->forceFill([
            'read_at' => now()->subDays(8),
            'created_at' => now()->subDays(8),
        ])->saveQuietly();

        $data = app(TamuNotifikasiService::class)->untukUser($user);

        $this->assertCount(1, $data['items']);
        $this->assertSame('Tamu Baru', $data['items'][0]['nama']);
    }

    public function test_notifikasi_tidak_duplikat_untuk_tamu_yang_sama(): void
    {
        $user = $this->karyawanUser();
        $tamu = $this->tamu();

        // Simulasi pemrosesan ulang data tamu yang sama.
        app(TamuNotifikasiService::class)->kirim($tamu);

        $this->assertSame(1, TamuNotifikasi::query()
            ->where('user_id', $user->id)
            ->where('tamu_id', $tamu->id)
            ->count());
    }
}
