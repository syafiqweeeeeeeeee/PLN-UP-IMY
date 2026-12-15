<?php

namespace App\Http\View\Composers;

use App\Models\User;
use App\Services\TamuNotifikasiService;
use Illuminate\View\View;

/**
 * Data header Portal Karyawan: nama karyawan yang login, jabatan/bidang
 * (Hirarki Organisasi), dan inisial avatar (maks 2 huruf) — pola sama
 * dengan TopbarComposer.
 *
 * Contoh tampilan jabatan: "Asisten Manager · Prod A (Operasi)" —
 * Level Jabatan + Sub-Bidang (label murni nama bidang, tanpa prefix
 * jabatan) + Bidang Utama dari data form Pengguna.
 */
class KaryawanLayoutComposer
{
    public function __construct(protected TamuNotifikasiService $notifikasi) {}

    public function compose(View $view): void
    {
        // RESPONS PARTIAL di level router (header X-Partial — layout karyawan):
        // branch partial tidak merender topbar, jadi data header TIDAK
        // diperlukan oleh layout-nya. Pengecualian: view anak (karyawan.*)
        // tetap membutuhkan $karyawanUser — mis. karyawan/profil memakai
        // $karyawanUser['initials']. Karena itu skip-nya dibatasi hanya
        // untuk view layout-nya sendiri; kalau semua view di-skip, halaman
        // profil akan 500 (undefined variable) dan router terpaksa fallback
        // ke full reload — membatalkan navigasi SPA di halaman itu.
        if (request()?->header('X-Partial') === '1' && $view->name() === 'layouts.karyawan') {
            return;
        }

        $user = auth()->user();

        $view->with('karyawanUser', [
            'name'     => $user?->name ?? 'Karyawan',
            'email'    => $user?->email ?? '',
            'role'     => $user?->role ?? 'Karyawan',
            'jabatan'  => self::jabatanLabel($user),
            'initials' => $this->initials($user?->name ?? '?'),
        ]);

        // Lonceng notifikasi hanya dirender oleh layout (bukan view anak),
        // jadi query notifikasi dibatasi ke layout saja.
        if ($view->name() === 'layouts.karyawan') {
            $view->with('karyawanNotifs', $this->notifikasi->untukUser($user));
        }
    }

    /**
     * Label jabatan dinamis untuk header & profil:
     * - Sub-bidang terisi → "Asisten Manager · Prod A (Operasi)"
     *   (Level Jabatan + Sub-Bidang label murni nama bidang + Bidang).
     * - Hanya bidang      → "Manager Bidang (Operasi)".
     * - Senior Manager    → "Senior Manager" (akses global).
     * - Tanpa data        → fallback kolom role / "Karyawan".
     */
    public static function jabatanLabel(?User $user): string
    {
        if ($user === null) {
            return 'Karyawan';
        }

        // Prefix jabatan hanya untuk 4 level aktif. Level legacy gabungan
        // ('staf_spv' → "Supervisor / Asisten Manager / Staf") tidak
        // dijadikan prefix — sub-bidang label pendek sudah cukup jelas.
        $levelLabel = User::LEVEL_JABATAN[$user->level_jabatan] ?? null;
        $deptLabel  = User::DEPARTMENTS[$user->department] ?? null;
        $subLabel   = User::subDepartmentLabel($user->department, $user->sub_department);

        if ($subLabel !== null) {
            // Sub label kini murni nama bidang ("Prod A") — konteks jabatan
            // tetap diberikan lewat Level Jabatan bila terisi.
            $sub = $levelLabel !== null ? "{$levelLabel} · {$subLabel}" : $subLabel;

            return $deptLabel !== null ? "{$sub} ({$deptLabel})" : $sub;
        }

        if ($levelLabel !== null) {
            return $deptLabel !== null ? "{$levelLabel} ({$deptLabel})" : $levelLabel;
        }

        return $user->role ?? 'Karyawan';
    }

    /**
     * Inisial nama untuk avatar (maks 2 huruf).
     */
    private function initials(string $name): string
    {
        $parts = preg_split('/\s+/', trim($name)) ?: [];

        if ($parts === []) {
            return '?';
        }

        $initials = strtoupper(mb_substr($parts[0], 0, 1));

        if (count($parts) > 1) {
            $initials .= strtoupper(mb_substr(end($parts), 0, 1));
        }

        return $initials;
    }
}
