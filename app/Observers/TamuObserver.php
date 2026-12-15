<?php

namespace App\Observers;

use App\Models\Tamu;
use App\Services\TamuNotifikasiService;

/**
 * TamuObserver — memicu notifikasi Portal Karyawan setiap kali data
 * kunjungan tamu BARU dicatat, dari jalur mana pun (form publik,
 * input manual admin, maupun portal karyawan).
 *
 * Didaftarkan di AppServiceProvider (Tamu::observe).
 */
class TamuObserver
{
    public function __construct(protected TamuNotifikasiService $notifikasi) {}

    public function created(Tamu $tamu): void
    {
        $this->notifikasi->kirim($tamu);
    }
}
