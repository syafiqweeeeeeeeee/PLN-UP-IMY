<?php

namespace App\Http\Controllers;

use App\Models\Bidang;
use App\Models\Department;
use App\Models\Tamu;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * TamuDocumentController — penyaji dokumen sensitif tamu (berkas pendukung:
 * arsip ZIP/RAR, PDF, atau gambar berisi KTP, surat permohonan, dll.)
 * dari disk PRIVAT.
 *
 * File TIDAK bisa diakses via URL publik /storage. Semua permintaan
 * melewati middleware auth + permission (didefinisikan pada route),
 * lalu controller meng-stream file dari storage/app/private/dokumen.
 *
 * Response diberi header no-store karena berisi data pribadi
 * (KTP = data pribadi spesifik, lihat UU PDP).
 */
class TamuDocumentController extends Controller
{
    /**
     * Unduh arsip dokumen ZIP tamu (attachment).
     *
     * Dipakai panel admin (admin.tamu.dokumen) dan Data Tamu Portal
     * Karyawan (karyawan.tamu.dokumen). Untuk konteks karyawan, akses
     * dibatasi secara data-level: pemilik kunjungan, bidang/unit kerja
     * yang sama, atau Super Admin/level global.
     */
    public function dokumen(Request $request, Tamu $tamu): StreamedResponse
    {
        $this->authorizeDocumentAccess($request, $tamu);

        return $this->serveTamuDocument($tamu);
    }

    /**
     * Dokumen untuk halaman Kunjungan Tamu Portal Karyawan — hanya
     * pemilik kunjungan (orang_ditemui_user_id) yang boleh membuka.
     */
    public function dokumenKaryawan(Request $request, Tamu $tamu): StreamedResponse
    {
        $user = $request->user();

        abort_unless(
            $user !== null
                && $tamu->orang_ditemui_user_id !== null
                && (int) $tamu->orang_ditemui_user_id === (int) $user->id,
            403,
            'Anda tidak berwenang mengakses dokumen tamu ini.'
        );

        return $this->serveTamuDocument($tamu);
    }

    /** 404 bila tamu tidak punya lampiran, lalu stream dari disk privat. */
    private function serveTamuDocument(Tamu $tamu): StreamedResponse
    {
        abort_unless($tamu->dokumen_zip, 404, 'Tamu tidak memiliki lampiran dokumen.');

        return $this->serve($tamu->dokumen_zip);
    }

    /**
     * Otorisasi data-level dokumen tamu (ASVS V8.2.2).
     */
    private function authorizeDocumentAccess(Request $request, Tamu $tamu): void
    {
        $user = $request->user();

        abort_unless(
            $user !== null && $user->hasPermission('tamu.view'),
            403,
            'Anda tidak berwenang mengakses dokumen tamu ini.'
        );

        // Panel admin memiliki konteks pengelolaan buku tamu sendiri
        // (middleware role.scope:admin + permission tamu.view).
        if (! $request->routeIs('karyawan.tamu.dokumen')) {
            return;
        }

        abort_unless(
            $this->bolehAksesDokumenDataTamu($user, $tamu),
            403,
            'Anda tidak berwenang mengakses dokumen tamu ini.'
        );
    }

    private function bolehAksesDokumenDataTamu(User $user, Tamu $tamu): bool
    {
        // Super Admin / level global (Senior Manager) — bypass scoping data.
        if ($user->bypassesDataScoping()) {
            return true;
        }

        // Penugasan langsung: akun ini adalah "orang yang ditemui".
        if ($tamu->orang_ditemui_user_id !== null
            && (int) $tamu->orang_ditemui_user_id === (int) $user->id) {
            return true;
        }

        // Terikat bidang/unit kerja: hanya tamu pada bidang/unit yang sama.
        return $this->tamuDalamBidangUser($tamu, $user);
    }

    private function tamuDalamBidangUser(Tamu $tamu, User $user): bool
    {
        $actorDept = $user->boundDepartment();
        $actorBidang = $user->bidang_id !== null
            ? Bidang::query()->find((int) $user->bidang_id)
            : null;

        if ($actorDept === null && $actorBidang === null) {
            return false;
        }

        // 1) Cocokkan lewat akun "orang yang ditemui" yang tertaut.
        if ($tamu->orang_ditemui_user_id !== null) {
            $target = User::query()->find((int) $tamu->orang_ditemui_user_id);

            if ($target !== null) {
                $targetDept = $target->boundDepartment();

                if ($actorDept !== null && $targetDept !== null && $actorDept === $targetDept) {
                    return true;
                }

                if ($actorBidang !== null && $target->bidang_id !== null) {
                    $targetBidang = Bidang::query()->find((int) $target->bidang_id);

                    if ($targetBidang !== null && $this->bidangSamaDalamCakupan($actorBidang, $targetBidang)) {
                        return true;
                    }
                }
            }
        }

        // 2) Cocokkan nama bidang pada data tamu dengan bidang/unit user.
        $tujuan = trim((string) $tamu->tujuan_ditemui);

        if ($tujuan === '') {
            return false;
        }

        $tujuanBidang = Bidang::query()->where('nama', $tujuan)->first();

        if ($actorBidang !== null) {
            if (trim((string) $actorBidang->nama) === $tujuan) {
                return true;
            }

            if ($tujuanBidang !== null && $this->bidangSamaDalamCakupan($actorBidang, $tujuanBidang)) {
                return true;
            }
        }

        if ($actorDept !== null) {
            $labels = array_filter([
                Department::byCode($actorDept)?->name,
                User::DEPARTMENTS[$actorDept] ?? null,
            ]);

            foreach ($labels as $label) {
                if (mb_strtolower(trim((string) $label)) === mb_strtolower($tujuan)) {
                    return true;
                }
            }

            if ($tujuanBidang !== null && $tujuanBidang->departmentCode() === $actorDept) {
                return true;
            }
        }

        return false;
    }

    private function bidangSamaDalamCakupan(Bidang $actorBidang, Bidang $targetBidang): bool
    {
        if ((int) $actorBidang->id === (int) $targetBidang->id) {
            return true;
        }

        $actorCode = $actorBidang->departmentCode();
        $targetCode = $targetBidang->departmentCode();

        if ($actorCode !== null && $targetCode !== null && $actorCode === $targetCode) {
            return true;
        }

        // Bidang induk mencakup anak/subbidang di bawahnya.
        $node = $targetBidang->parent_id !== null
            ? Bidang::query()->find((int) $targetBidang->parent_id)
            : null;
        $seen = [];

        while ($node !== null && ! in_array((int) $node->id, $seen, true)) {
            if ((int) $node->id === (int) $actorBidang->id) {
                return true;
            }

            $seen[] = (int) $node->id;
            $node = $node->parent_id !== null
                ? Bidang::query()->find((int) $node->parent_id)
                : null;
        }

        return false;
    }

    /**
     * Stream file dari disk 'private' dengan header keamanan.
     * PDF/gambar ditampilkan inline; tipe lain (ZIP/RAR/dll.) diunduh.
     */
    private function serve(string $path): StreamedResponse
    {
        abort_unless(Storage::disk('private')->exists($path), 404, 'File dokumen tidak ditemukan.');

        /** @var \Illuminate\Filesystem\FilesystemAdapter $disk */
        $disk = Storage::disk('private');

        $filename = basename($path);
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $inline = in_array($extension, ['pdf', 'jpg', 'jpeg', 'png', 'gif', 'webp'], true);

        $response = $disk->response($path, $filename, [
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);

        $response->headers->set(
            'Content-Disposition',
            ($inline ? 'inline' : 'attachment') . '; filename="' . addslashes($filename) . '"'
        );

        return $response;
    }
}
