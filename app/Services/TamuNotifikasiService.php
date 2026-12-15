<?php

namespace App\Services;

use App\Models\Tamu;
use App\Models\TamuNotifikasi;
use App\Models\User;
use Illuminate\Support\Facades\Schema;

/**
 * TamuNotifikasiService — sumber tunggal notifikasi kunjungan tamu
 * pada Portal Karyawan.
 *
 * PENERIMA (berurutan, berhenti di yang pertama cocok):
 *   1. Relasi akun `tamus.orang_ditemui_user_id` (paling akurat).
 *   2. Kecocokan nama `orang_ditemui` dengan nama akun (data lama /
 *      pendaftaran yang hanya mengirim teks nama).
 *   3. Kecocokan unit tujuan `tujuan_ditemui` dengan nama Master Bidang
 *      akun — hanya bila tidak ada orang spesifik yang cocok.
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
        return $this->tabelSiap ??= Schema::hasTable('tamu_notifikasis');
    }

    /**
     * Buat notifikasi untuk seluruh penerima data tamu ini.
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
            $notifikasi = TamuNotifikasi::firstOrCreate([
                'user_id' => $userId,
                'tamu_id' => $tamu->id,
            ]);

            if ($notifikasi->wasRecentlyCreated) {
                $dibuat++;
            }
        }

        return $dibuat;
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
        $tamu = $notifikasi->tamu;
        $waktu = $tamu?->checked_in_at ?? $tamu?->created_at;

        return [
            'id' => $notifikasi->id,
            'tamu_id' => $notifikasi->tamu_id,
            'nama' => $tamu?->nama ?? 'Tamu',
            'instansi' => $tamu?->instansi ?? '',
            'keperluan' => $tamu?->keperluan ?? '',
            'waktu' => $waktu?->translatedFormat('d M Y, H:i') ?? '—',
            'unread' => $notifikasi->read_at === null,
            'url' => route('karyawan.kunjungan-tamu'),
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
