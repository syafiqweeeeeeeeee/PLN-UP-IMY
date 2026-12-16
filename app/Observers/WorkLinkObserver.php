<?php

namespace App\Observers;

use App\Models\WorkLink;
use App\Services\TamuNotifikasiService;

/**
 * WorkLinkObserver — memicu notifikasi Portal Karyawan saat Link
 * Kerja baru ditambahkan/diaktifkan, hanya ke karyawan yang berhak
 * mengakses link tersebut.
 */
class WorkLinkObserver
{
    public function __construct(protected TamuNotifikasiService $notifikasi) {}

    public function created(WorkLink $link): void
    {
        if ($link->is_active) {
            $this->notifikasi->kirimLinkKerja($link);
        }
    }

    public function updated(WorkLink $link): void
    {
        if ($link->is_active
            && $link->wasChanged(['is_active', 'category', 'bidang_id', 'jabatan_id', 'department', 'sub_department'])) {
            $this->notifikasi->kirimLinkKerja($link);
        }
    }
}
