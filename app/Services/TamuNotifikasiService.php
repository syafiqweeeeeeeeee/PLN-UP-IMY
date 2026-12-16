<?php

namespace App\Services;

use App\Models\Announcement;
use App\Models\Department;
use App\Models\News;
use App\Models\Tamu;
use App\Models\TamuNotifikasi;
use App\Models\User;
use App\Models\WorkLink;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * TamuNotifikasiService — sumber tunggal notifikasi lonceng Portal
 * Karyawan untuk seluruh jenis pemberitahuan:
 *
 * 1. KUNJUNGAN TAMU (personal) — hanya akun karyawan yang dituju tamu.
 * 2. BERITA / PENGUMUMAN — hanya akun yang berhak melihat item sesuai
 *    target publikasi dan cakupan bidangnya.
 * 3. LINK KERJA BARU — hanya akun yang memiliki akses ke link sesuai
 *    logika visibilitas Link Kerja (umum / bidang / sub-bidang).
 *
 * Notifikasi TIDAK pernah dibuat untuk akun nonaktif.
 */
class TamuNotifikasiService
{
    /** Jumlah notifikasi terbaru yang ditampilkan di dropdown header. */
    public const LIMIT = 4;

    /** Notifikasi sudah dibaca yang lebih tua dari ini tidak ditampilkan. */
    private const RETENTION_DAYS = 7;

    /** Hasil cek tabel untuk request ini (null = belum dicek). */
    private ?bool $tabelSiap = null;

    /**
     * Apakah tabel notifikasi sudah tersedia? Lingkungan yang belum
     * menjalankan migrasi tetap bisa membuka Portal Karyawan (tanpa
     * notifikasi) alih-alih mendapat 500 "table not found".
     */
    private function tabelSiap(): bool
    {
        if ($this->tabelSiap !== null) {
            return $this->tabelSiap;
        }

        if (! Schema::hasTable('tamu_notifikasis')) {
            return $this->tabelSiap = false;
        }

        // Tabel lama (sebelum migrasi 2026_12_16) belum punya kolom
        // jenis/sumber notifikasi. Jangan lempar QueryException ke halaman
        // portal — perlakukan sama seperti tabel belum tersedia sampai
        // migrasi dijalankan.
        foreach (['type', 'source_type', 'source_id', 'title', 'body', 'url'] as $kolom) {
            if (! Schema::hasColumn('tamu_notifikasis', $kolom)) {
                return $this->tabelSiap = false;
            }
        }

        return $this->tabelSiap = true;
    }

    /**
     * Buat notifikasi kunjungan tamu (personal) untuk akun yang dituju.
     *
     * @return int Jumlah notifikasi BARU yang dibuat.
     */
    public function kirim(Tamu $tamu): int
    {
        if (! $this->tabelSiap()) {
            return 0;
        }

        $dibuat = 0;

        foreach ($this->penerimaUntuk($tamu) as $userId) {
            $notifikasi = TamuNotifikasi::firstOrCreate(
                [
                    'user_id' => $userId,
                    'tamu_id' => $tamu->id,
                ],
                [
                    'type' => TamuNotifikasi::TYPE_TAMU,
                    'source_type' => TamuNotifikasi::TYPE_TAMU,
                    'source_id' => $tamu->id,
                ]
            );

            if ($notifikasi->wasRecentlyCreated) {
                $dibuat++;
            }
        }

        return $dibuat;
    }

    /**
     * Kirim notifikasi berita yang baru dipublikasikan ke portal.
     * Berita hanya tampil di portal bila target publikasi 'portal'/'all'.
     * Tidak ada batasan bidang pada Berita → seluruh karyawan aktif.
     */
    public function kirimBerita(News $news): int
    {
        if (! $this->tabelSiap() || ! $this->kontenTampilDiPortal($news)) {
            return 0;
        }

        return $this->kirimKeBanyak(
            $this->semuaKaryawanAktif(),
            TamuNotifikasi::TYPE_BERITA,
            'news',
            (int) $news->id,
            (string) $news->title,
            $this->ringkasan($news->excerpt),
            route('karyawan.informasi.detail', [
                'type' => 'berita',
                'slug' => $news->slug ?: $news->id,
            ])
        );
    }

    /**
     * Kirim notifikasi pengumuman yang baru dipublikasikan ke portal,
     * hanya ke karyawan yang masuk cakupan target/bidang pengumuman.
     */
    public function kirimPengumuman(Announcement $announcement): int
    {
        if (! $this->tabelSiap() || ! $this->kontenTampilDiPortal($announcement)) {
            return 0;
        }

        return $this->kirimKeBanyak(
            $this->penerimaUntukPengumuman($announcement),
            TamuNotifikasi::TYPE_PENGUMUMAN,
            'announcement',
            (int) $announcement->id,
            (string) $announcement->title,
            $this->ringkasan($announcement->excerpt),
            route('karyawan.informasi.detail', [
                'type' => 'pengumuman',
                'slug' => $announcement->slug ?: $announcement->id,
            ])
        );
    }

    /**
     * Kirim notifikasi Link Kerja baru ke karyawan yang berhak
     * mengakses link tersebut (umum / bidang / sub-bidang).
     */
    public function kirimLinkKerja(WorkLink $link): int
    {
        if (! $this->tabelSiap() || ! $link->is_active) {
            return 0;
        }

        return $this->kirimKeBanyak(
            $this->penerimaUntukLink($link),
            TamuNotifikasi::TYPE_LINK,
            'work_link',
            (int) $link->id,
            (string) $link->title,
            $this->ringkasan($link->description),
            route('karyawan.link')
        );
    }

    /**
     * Buat baris notifikasi untuk sekumpulan akun, idempoten per
     * (user, jenis, source).
     *
     * @param  array<int, int>  $userIds
     */
    private function kirimKeBanyak(
        array $userIds,
        string $type,
        string $sourceType,
        int $sourceId,
        string $title,
        ?string $body,
        string $url
    ): int {
        $dibuat = 0;

        foreach (array_unique(array_map('intval', $userIds)) as $userId) {
            $notifikasi = TamuNotifikasi::firstOrCreate(
                [
                    'user_id' => $userId,
                    'source_type' => $sourceType,
                    'source_id' => $sourceId,
                ],
                [
                    'tamu_id' => null,
                    'type' => $type,
                    'title' => $title,
                    'body' => $body,
                    'url' => $url,
                ]
            );

            if ($notifikasi->wasRecentlyCreated) {
                $dibuat++;
            }
        }

        return $dibuat;
    }

    /**
     * Apakah konten (berita/pengumuman) benar-benar tampil di Portal
     * Karyawan? Wajib terbit dan target publikasinya portal/all.
     */
    private function kontenTampilDiPortal(News|Announcement $konten): bool
    {
        if (! $konten->is_published) {
            return false;
        }

        return in_array($konten->target_publication ?? 'all', ['portal', 'all'], true);
    }

    /**
     * Penerima pengumuman:
     * - Tanpa batasan bidang (department_id NULL) → seluruh karyawan.
     * - Terikat bidang → hanya karyawan pada bidang tersebut (termasuk
     *   akun dengan akses global yang memang dapat melihat semua bidang).
     *
     * @return array<int, int>
     */
    public function penerimaUntukPengumuman(Announcement $announcement): array
    {
        if (! $this->kontenTampilDiPortal($announcement)) {
            return [];
        }

        if ($announcement->department_id === null) {
            return $this->semuaKaryawanAktif();
        }

        $departmentId = (int) $announcement->department_id;
        $departmentCode = Department::find($departmentId)?->code;

        return $this->karyawanAktif()
            ->filter(function (User $user) use ($departmentId, $departmentCode) {
                if ($user->bypassesDataScoping()) {
                    return true;
                }

                if ($user->bidangId() !== null && (int) $user->bidangId() === $departmentId) {
                    return true;
                }

                if ($departmentCode !== null
                    && ($user->boundDepartment() === $departmentCode
                        || $user->department === $departmentCode)) {
                    return true;
                }

                // Akun yang ditautkan ke Master Bidang (bidang/sub-bidang)
                // ikut tercakup bila kode bidangnya sama.
                if ($departmentCode !== null && $user->bidang_id !== null) {
                    $bidang = \App\Models\Bidang::query()->find($user->bidang_id);

                    if ($bidang !== null && $bidang->departmentCode() === $departmentCode) {
                        return true;
                    }
                }

                return false;
            })
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * Penerima Link Kerja sesuai logika visibilitas portal:
     * - 'umum' → seluruh karyawan aktif.
     * - 'khusus' → hanya karyawan yang lolos scoping Bidang/Sub-Bidang
     *   serta aturan hierarki yang sama dengan PortalContentService.
     *
     * @return array<int, int>
     */
    public function penerimaUntukLink(WorkLink $link): array
    {
        if (! $link->is_active) {
            return [];
        }

        if ($link->category === WorkLink::CATEGORY_UMUM) {
            return $this->semuaKaryawanAktif();
        }

        return $this->karyawanAktif()
            ->filter(fn (User $user) => $this->bisaMelihatLink($user, $link))
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * Cek apakah satu akun dapat melihat satu Link Kerja, memakai
     * aturan global scope WorkLink + filter hierarki PortalContentService.
     */
    private function bisaMelihatLink(User $user, WorkLink $link): bool
    {
        if (! $link->is_active) {
            return false;
        }

        if ($link->category === WorkLink::CATEGORY_UMUM) {
            return true;
        }

        // 1) Scoping bidang/sub-bidang yang sama dengan global scope model.
        $query = WorkLink::withoutGlobalScope(\App\Models\Scopes\ScopedToUserDepartment::class)
            ->whereKey($link->getKey());

        if (! $user->bypassesDataScoping()) {
            $link->applyDataScoping($query, $user);
        }

        if (! $query->exists()) {
            return false;
        }

        // 2) Filter hierarki/level yang sama dengan workLinksFor().
        $data = $link->toPortalArray();

        if ($user->isSuperAdmin() || User::isGlobalLevel($user->level_jabatan)) {
            return true;
        }

        $isUmum = ($data['category'] ?? '') === WorkLink::CATEGORY_UMUM;
        $isMasterTargeted = ($data['bidang_id'] ?? null) !== null;

        if ($isUmum) {
            return true;
        }

        if ($user->level_jabatan === 'manager_bidang') {
            if ($user->department === null) {
                return $isMasterTargeted;
            }

            return $isMasterTargeted || ($data['department'] ?? null) === $user->department;
        }

        if (User::subDepartmentRequired($user->level_jabatan)) {
            if ($user->department === null || $user->sub_department === null) {
                return $isMasterTargeted;
            }

            return $isMasterTargeted
                || (($data['department'] ?? null) === $user->department
                    && ($data['sub_department'] ?? null) === $user->sub_department);
        }

        return false;
    }

    /**
     * Seluruh akun karyawan aktif.
     *
     * @return Collection<int, User>
     */
    private function karyawanAktif(): Collection
    {
        return User::query()
            ->where('is_active', true)
            ->get();
    }

    /**
     * ID seluruh akun karyawan aktif.
     *
     * @return array<int, int>
     */
    private function semuaKaryawanAktif(): array
    {
        return User::query()
            ->where('is_active', true)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    private function ringkasan(?string $teks): ?string
    {
        $teks = trim((string) $teks);

        return $teks === '' ? null : \Illuminate\Support\Str::limit($teks, 160);
    }

    /**
     * Daftar id akun karyawan yang harus menerima notifikasi tamu ini.
     *
     * @return array<int, int>
     */
    public function penerimaUntuk(Tamu $tamu): array
    {
        $userId = $tamu->orang_ditemui_user_id !== null
            ? (int) $tamu->orang_ditemui_user_id
            : Tamu::resolveOrangDitemuiUserId($tamu->orang_ditemui);

        if ($userId !== null) {
            return $this->hanyaAktif([$userId]);
        }

        return $this->penerimaUnit($tamu->tujuan_ditemui);
    }

    /**
     * Fallback unit tujuan: akun aktif yang terikat pada Master Bidang
     * dengan nama sama dengan `tujuan_ditemui`.
     *
     * @return array<int, int>
     */
    private function penerimaUnit(?string $unit): array
    {
        $unit = trim((string) $unit);

        if ($unit === '') {
            return [];
        }

        return User::query()
            ->where('is_active', true)
            ->whereNotNull('bidang_id')
            ->whereHas('bidangRef', fn ($query) => $query
                ->whereRaw('LOWER(TRIM(nama)) = ?', [mb_strtolower($unit)]))
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * Saring id akun yang benar-benar ada & aktif.
     *
     * @param  array<int, int>  $ids
     * @return array<int, int>
     */
    private function hanyaAktif(array $ids): array
    {
        return User::query()
            ->whereIn('id', $ids)
            ->where('is_active', true)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * Data dropdown lonceng untuk satu akun: item terbaru + jumlah
     * belum dibaca.
     *
     * @return array{items: array<int, array<string, mixed>>, unread_count: int}
     */
    public function untukUser(?User $user, int $limit = self::LIMIT): array
    {
        if ($user === null || ! $this->tabelSiap()) {
            return ['items' => [], 'unread_count' => 0];
        }

        // Tampilkan maksimal 4 item terbaru di dropdown.
        $limit = max(1, min($limit, self::LIMIT));

        $query = TamuNotifikasi::query()->where('user_id', $user->id);

        $unread = (clone $query)->belumDibaca()->count();

        $cutoff = now()->subDays(self::RETENTION_DAYS);

        $items = $query
            ->where(function ($listQuery) use ($cutoff) {
                // Sembunyikan notifikasi yang sudah dibaca & berusia > 7 hari.
                $listQuery->whereNull('read_at')
                    ->orWhere('created_at', '>=', $cutoff);
            })
            ->with(['tamu' => fn ($tamu) => $tamu->select(
                'id', 'nama', 'instansi', 'keperluan', 'tanggal_kunjungan',
                'checked_in_at', 'created_at'
            )])
            ->latest('id')
            ->limit($limit)
            ->get()
            ->map(fn (TamuNotifikasi $notifikasi) => $this->itemPayload($notifikasi))
            ->values()
            ->all();

        return [
            'items' => $items,
            'unread_count' => $unread,
        ];
    }

    /**
     * Payload satu notifikasi untuk dropdown (server-side & JSON poll).
     *
     * @return array<string, mixed>
     */
    public function itemPayload(TamuNotifikasi $notifikasi): array
    {
        $type = $notifikasi->type ?: TamuNotifikasi::TYPE_TAMU;

        if ($type === TamuNotifikasi::TYPE_TAMU || $notifikasi->tamu_id !== null) {
            $tamu = $notifikasi->tamu;
            $waktu = $tamu?->checked_in_at ?? $tamu?->created_at;

            return [
                'id' => $notifikasi->id,
                'tamu_id' => $notifikasi->tamu_id,
                'type' => TamuNotifikasi::TYPE_TAMU,
                'nama' => $tamu?->nama ?? 'Tamu',
                'title' => $tamu?->nama ?? 'Tamu',
                'judul' => $tamu?->nama ?? 'Tamu',
                'instansi' => $tamu?->instansi ?? '',
                'keperluan' => $tamu?->keperluan ?? '',
                'body' => $tamu?->keperluan ?? '',
                'message' => $tamu?->keperluan ?? '',
                'waktu' => $waktu?->translatedFormat('d M Y, H:i') ?? '—',
                'created_at' => $notifikasi->created_at?->toIso8601String(),
                'unread' => $notifikasi->read_at === null,
                'url' => $notifikasi->url ?: route('karyawan.kunjungan-tamu'),
            ];
        }

        $label = match ($type) {
            TamuNotifikasi::TYPE_BERITA => 'Berita',
            TamuNotifikasi::TYPE_PENGUMUMAN => 'Pengumuman',
            TamuNotifikasi::TYPE_LINK => 'Link Kerja',
            default => 'Informasi',
        };

        $url = $notifikasi->url;
        if (! $url) {
            $url = match ($type) {
                TamuNotifikasi::TYPE_BERITA, TamuNotifikasi::TYPE_PENGUMUMAN => route('karyawan.informasi'),
                TamuNotifikasi::TYPE_LINK => route('karyawan.link'),
                default => route('karyawan.dashboard'),
            };
        }

        return [
            'id' => $notifikasi->id,
            'tamu_id' => null,
            'type' => $type,
            'nama' => $notifikasi->title ?? $label,
            'title' => $notifikasi->title ?? $label,
            'judul' => $notifikasi->title ?? $label,
            'instansi' => $label,
            'keperluan' => $notifikasi->body ?? '',
            'body' => $notifikasi->body ?? '',
            'message' => $notifikasi->body ?? '',
            'deskripsi' => $notifikasi->body ?? '',
            'waktu' => $notifikasi->created_at?->translatedFormat('d M Y, H:i') ?? '—',
            'created_at' => $notifikasi->created_at?->toIso8601String(),
            'unread' => $notifikasi->read_at === null,
            'url' => $url,
        ];
    }

    /** Jumlah notifikasi belum dibaca milik satu akun. */
    public function jumlahBelumDibaca(User $user): int
    {
        if (! $this->tabelSiap()) {
            return 0;
        }

        return TamuNotifikasi::query()
            ->where('user_id', $user->id)
            ->belumDibaca()
            ->count();
    }
}
