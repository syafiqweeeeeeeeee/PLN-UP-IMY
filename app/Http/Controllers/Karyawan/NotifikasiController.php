<?php

namespace App\Http\Controllers\Karyawan;

use App\Http\Controllers\Controller;
use App\Models\TamuNotifikasi;
use App\Services\TamuNotifikasiService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * NotifikasiController (Portal Karyawan) — endpoint lonceng notifikasi
 * kunjungan tamu di header portal.
 *
 * index():     JSON daftar notifikasi terbaru + jumlah belum dibaca
 *              (dipakai JS saat dropdown dibuka / polling ringan).
 * baca():      tandai SATU notifikasi milik akun ini sudah dibaca.
 * bacaSemua(): tandai seluruh notifikasi akun ini sudah dibaca.
 *
 * Semua aksi dibatasi kepemilikan akun (user_id) — akun lain tidak
 * bisa membaca/menandai notifikasi orang lain (dibalas 404 agar
 * keberadaan data tidak bocor).
 */
class NotifikasiController extends Controller
{
    public function __construct(protected TamuNotifikasiService $notifikasi) {}

    public function index(Request $request): JsonResponse
    {
        $data = $this->notifikasi->untukUser($request->user());

        return response()->json([
            'unread_count' => $data['unread_count'],
            'items' => $data['items'],
        ]);
    }

    public function baca(Request $request, TamuNotifikasi $notifikasi): JsonResponse|RedirectResponse
    {
        abort_unless((int) $notifikasi->user_id === (int) $request->user()->id, 404);

        $notifikasi->tandaiDibaca();

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'unread_count' => $this->notifikasi->jumlahBelumDibaca($request->user()),
            ]);
        }

        return redirect()->route('karyawan.kunjungan-tamu');
    }

    public function bacaSemua(Request $request): JsonResponse|RedirectResponse
    {
        TamuNotifikasi::query()
            ->where('user_id', $request->user()->id)
            ->belumDibaca()
            ->update(['read_at' => now()]);

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'unread_count' => 0]);
        }

        return redirect()->back();
    }
}
