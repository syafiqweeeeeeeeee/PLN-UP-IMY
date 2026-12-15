<?php

namespace App\Http\Controllers;

use App\Models\Tamu;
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
     */
    public function dokumen(Tamu $tamu): StreamedResponse
    {
        abort_unless($tamu->dokumen_zip, 404, 'Tamu tidak memiliki lampiran dokumen.');

        return $this->serve($tamu->dokumen_zip);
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

        return $this->dokumen($tamu);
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
