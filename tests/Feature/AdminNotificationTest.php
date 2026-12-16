<?php

namespace Tests\Feature;

use App\Models\Announcement;
use App\Models\News;
use App\Models\Tamu;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * NOTIFIKASI TOPBAR ADMIN
 *
 * Mencakup tiga jenis notifikasi (tamu baru, draft konten, aktivitas
 * pengguna/sistem), aksi mark as read per item, dan tandai semua dibaca.
 */
class AdminNotificationTest extends TestCase
{
    use RefreshDatabase;

    private function adminUser(): User
    {
        return $this->userWithPermissions([
            'tamu.view', 'news.view', 'announcements.view',
            'users.view', 'activity_logs.view',
        ], [
            'name' => 'Admin Notifikasi',
            'role' => 'Administrator',
        ]);
    }

    private function buatTamu(string $nama, string $tujuan = 'Divisi IT'): Tamu
    {
        return Tamu::forceCreate([
            'nik'            => '3201' . str_pad((string) random_int(0, 999999999999), 12, '0', STR_PAD_LEFT),
            'nama'           => $nama,
            'instansi'       => 'PT Uji',
            'no_hp'          => '081298765432',
            'email'          => 'tamu@contoh.id',
            'tujuan_ditemui' => $tujuan,
            'orang_ditemui'  => $tujuan,
            'jumlah_tamu'    => 1,
            'tanggal_kunjungan' => now()->addDay(),
            'keperluan'      => 'Koordinasi.',
        ]);
    }

    public function test_notifikasi_tamu_baru_menampilkan_nama_tujuan_waktu_dan_tautan(): void
    {
        $tamu = $this->buatTamu('Rina Wijaya', 'Bidang Produksi');

        $response = $this->actingAs($this->adminUser())->get(route('admin.dashboard'));

        $response->assertOk()
            ->assertSee('Rina Wijaya')
            ->assertSee('Bidang Produksi')
            ->assertSee(route('admin.tamu.index'), false)
            ->assertSee('Tandai semua dibaca')
            ->assertSee('notifReadAll', false)
            ->assertSee('Lihat semua aktivitas')
            ->assertSee(route('admin.activity-logs.index'), false);

        $data = $this->actingAs($this->adminUser())
            ->getJson(route('admin.notifications.poll'))
            ->assertOk()
            ->json();

        $item = collect($data['items'])->firstWhere('key', 'tamu:' . $tamu->id);
        $this->assertNotNull($item);
        $this->assertTrue($item['unread']);
        $this->assertStringContainsString('Rina Wijaya', $item['text']);
        $this->assertStringContainsString('Bidang Produksi', $item['text']);
        $this->assertNotEmpty($item['time']);
    }

    public function test_notifikasi_draft_berita_dan_pengumuman_mengarah_ke_menunya(): void
    {
        News::create([
            'title' => 'Draft Berita Uji', 'slug' => 'draft-berita-uji', 'category' => 'umum',
            'excerpt' => 'e', 'content' => 'c', 'author' => 'a', 'is_published' => false,
        ]);
        Announcement::create([
            'title' => 'Draft Pengumuman Uji', 'slug' => 'draft-pengumuman-uji', 'category' => 'umum',
            'excerpt' => 'e', 'content' => 'c', 'is_published' => false,
        ]);

        $data = $this->actingAs($this->adminUser())
            ->getJson(route('admin.notifications.poll'))
            ->assertOk()
            ->json();

        $items = collect($data['items']);
        $berita = $items->firstWhere('text', 'Draft berita: Draft Berita Uji');
        $pengumuman = $items->firstWhere('text', 'Draft pengumuman: Draft Pengumuman Uji');

        $this->assertNotNull($berita);
        $this->assertSame(route('admin.news.index'), $berita['url']);
        $this->assertNotNull($pengumuman);
        $this->assertSame(route('admin.announcements.index'), $pengumuman['url']);
        $this->assertSame(2, $data['draft_count']);
    }

    public function test_notifikasi_aktivitas_pengguna_baru_dan_log_penting(): void
    {
        $now = now();
        ActivityLogger::appendEntry(ActivityLogger::filePathFor($now), [
            'id' => (string) Str::uuid(),
            'timestamp' => $now->copy()->utc()->toIso8601String(),
            'event_type' => 'create',
            'module' => 'pengguna',
            'actor' => ['id' => 1, 'name' => 'Super Admin', 'email' => null, 'role' => 'Administrator'],
            'context' => ['ip' => '127.0.0.1', 'user_agent' => 'test'],
            'payload' => [
                'description' => 'menambahkan akun pengguna "Dewi Baru" (dewi@contoh.id)',
                'module_label' => 'Pengguna',
                'subject_id' => 20,
            ],
        ]);
        ActivityLogger::appendEntry(ActivityLogger::filePathFor($now), [
            'id' => (string) Str::uuid(),
            'timestamp' => $now->copy()->subMinute()->utc()->toIso8601String(),
            'event_type' => 'delete',
            'module' => 'berita',
            'actor' => ['id' => 1, 'name' => 'Super Admin', 'email' => null, 'role' => 'Administrator'],
            'context' => ['ip' => '127.0.0.1', 'user_agent' => 'test'],
            'payload' => [
                'description' => 'menghapus berita "Lama"',
                'module_label' => 'Berita',
            ],
        ]);

        $data = $this->actingAs($this->adminUser())
            ->getJson(route('admin.notifications.poll'))
            ->assertOk()
            ->json();

        $items = collect($data['items']);
        $pengguna = $items->firstWhere('type', 'user');
        $activity = $items->firstWhere('type', 'activity');

        $this->assertNotNull($pengguna);
        $this->assertStringContainsString('Dewi Baru', $pengguna['text']);
        $this->assertSame(route('admin.users.index'), $pengguna['url']);
        $this->assertNotNull($activity);
        $this->assertStringContainsString('menghapus berita', $activity['text']);
        $this->assertSame(route('admin.activity-logs.index'), $activity['url']);
        $this->assertGreaterThanOrEqual(2, $data['unread_count']);
    }

    public function test_mark_as_read_per_item_dan_tandai_semua_dibaca(): void
    {
        $admin = $this->adminUser();
        $tamu1 = $this->buatTamu('Tamu Satu');
        $tamu2 = $this->buatTamu('Tamu Dua');

        $this->actingAs($admin)
            ->getJson(route('admin.notifications.poll'))
            ->assertOk()
            ->assertJsonPath('unread_count', 2);

        // Tandai satu item dibaca → tersisa 1 belum dibaca
        $this->actingAs($admin)
            ->postJson(route('admin.notifications.read'), ['key' => 'tamu:' . $tamu2->id])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('unread_count', 1);

        $this->assertDatabaseHas('admin_notification_reads', [
            'user_id' => $admin->id,
            'notification_key' => 'tamu:' . $tamu2->id,
        ]);

        // Tandai semua dibaca → 0 dan penanda tamu ikut maju
        $this->actingAs($admin)
            ->postJson(route('admin.notifications.read-all'))
            ->assertOk()
            ->assertJsonPath('unread_count', 0);

        $this->actingAs($admin)
            ->getJson(route('admin.notifications.poll'))
            ->assertOk()
            ->assertJsonPath('unread_count', 0)
            ->assertJsonPath('new_tamu_count', 0);

        $this->assertSame((int) Tamu::max('id'), (int) $admin->fresh()->last_seen_tamu_id);
        $this->assertNotNull($tamu1->id);
    }

    public function test_tandai_semua_dibaca_persisten_untuk_semua_jenis_notifikasi(): void
    {
        $admin = $this->adminUser();

        News::create([
            'title' => 'Draft Berita Persisten', 'slug' => 'draft-berita-persisten', 'category' => 'umum',
            'excerpt' => 'e', 'content' => 'c', 'author' => 'a', 'is_published' => false,
        ]);
        Announcement::create([
            'title' => 'Draft Pengumuman Persisten', 'slug' => 'draft-pengumuman-persisten', 'category' => 'umum',
            'excerpt' => 'e', 'content' => 'c', 'is_published' => false,
        ]);
        $this->buatTamu('Tamu Persisten');

        $now = now();
        ActivityLogger::appendEntry(ActivityLogger::filePathFor($now), [
            'id' => (string) Str::uuid(),
            'timestamp' => $now->copy()->utc()->toIso8601String(),
            'event_type' => 'delete',
            'module' => 'berita',
            'actor' => ['id' => 1, 'name' => 'Admin', 'email' => null, 'role' => 'Administrator'],
            'context' => ['ip' => '127.0.0.1', 'user_agent' => 'test'],
            'payload' => ['description' => 'menghapus berita lama', 'module_label' => 'Berita'],
        ]);

        $before = $this->actingAs($admin)
            ->getJson(route('admin.notifications.poll'))
            ->assertOk()
            ->json();
        $this->assertGreaterThanOrEqual(4, $before['unread_count']);

        $after = $this->actingAs($admin)
            ->postJson(route('admin.notifications.read-all'))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('unread_count', 0)
            ->assertJsonPath('new_tamu_count', 0)
            ->json();

        // Semua item yang dikembalikan sudah tidak unread.
        $this->assertNotEmpty($after['items']);
        foreach ($after['items'] as $item) {
            $this->assertFalse($item['unread']);
        }

        // Poll berikutnya (setelah jeda waktu) tetap 0 — status baca persisten.
        $this->travel(5)->seconds();
        $this->actingAs($admin)
            ->getJson(route('admin.notifications.poll'))
            ->assertOk()
            ->assertJsonPath('unread_count', 0);

        // Watermark tersimpan di database untuk akun ini.
        $this->assertDatabaseHas('admin_notification_reads', [
            'user_id' => $admin->id,
            'notification_key' => \App\Services\NotificationService::READ_ALL_KEY,
        ]);

        // Notifikasi yang benar-benar baru setelah "tandai semua" tetap unread.
        News::create([
            'title' => 'Draft Berita Baru Setelah Baca', 'slug' => 'draft-berita-baru-setelah-baca', 'category' => 'umum',
            'excerpt' => 'e', 'content' => 'c', 'author' => 'a', 'is_published' => false,
        ]);

        $this->actingAs($admin)
            ->getJson(route('admin.notifications.poll'))
            ->assertOk()
            ->assertJsonPath('unread_count', 1);
    }

    public function test_mark_as_read_satu_draft_persisten_setelah_poll(): void
    {
        $admin = $this->adminUser();
        News::create([
            'title' => 'Draft Satuan', 'slug' => 'draft-satuan', 'category' => 'umum',
            'excerpt' => 'e', 'content' => 'c', 'author' => 'a', 'is_published' => false,
        ]);

        $data = $this->actingAs($admin)
            ->getJson(route('admin.notifications.poll'))
            ->assertOk()
            ->json();
        $item = collect($data['items'])->firstWhere('type', 'draft');
        $this->assertNotNull($item);

        $this->actingAs($admin)
            ->postJson(route('admin.notifications.read'), ['key' => $item['key']])
            ->assertOk()
            ->assertJsonPath('unread_count', 0);

        $this->actingAs($admin)
            ->getJson(route('admin.notifications.poll'))
            ->assertOk()
            ->assertJsonPath('unread_count', 0);
    }

    public function test_dropdown_admin_maksimal_4_item_terbaru(): void
    {
        $admin = $this->adminUser();

        for ($i = 1; $i <= 6; $i++) {
            $this->buatTamu('Tamu Terbaru ' . $i);
        }

        $data = $this->actingAs($admin)
            ->getJson(route('admin.notifications.poll'))
            ->assertOk()
            ->json();

        $this->assertCount(4, $data['items']);
        $this->assertStringContainsString('Tamu Terbaru 6', $data['items'][0]['text']);
    }

    public function test_notifikasi_admin_sudah_dibaca_lebih_dari_7_hari_tidak_ditampilkan(): void
    {
        $admin = $this->adminUser();
        $news = News::create([
            'title' => 'Draft Lama Sudah Dibaca', 'slug' => 'draft-lama-sudah-dibaca', 'category' => 'umum',
            'excerpt' => 'e', 'content' => 'c', 'author' => 'a', 'is_published' => false,
        ]);
        $news->forceFill(['updated_at' => now()->subDays(8)])->saveQuietly();

        $before = $this->actingAs($admin)
            ->getJson(route('admin.notifications.poll'))
            ->assertOk()
            ->json();
        $item = collect($before['items'])->firstWhere('type', 'draft');
        $this->assertNotNull($item);

        $this->actingAs($admin)
            ->postJson(route('admin.notifications.read'), ['key' => $item['key']])
            ->assertOk()
            ->assertJsonPath('unread_count', 0);

        $after = $this->actingAs($admin)
            ->getJson(route('admin.notifications.poll'))
            ->assertOk()
            ->assertJsonPath('unread_count', 0)
            ->json();

        $this->assertSame([], $after['items']);
    }

    public function test_mark_read_requires_key_dan_autentikasi(): void
    {
        $this->postJson(route('admin.notifications.read'), ['key' => 'tamu:1'])
            ->assertStatus(401);

        $this->actingAs($this->adminUser())
            ->postJson(route('admin.notifications.read'), [])
            ->assertStatus(422);
    }
}
