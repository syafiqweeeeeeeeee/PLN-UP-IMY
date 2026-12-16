<?php

namespace App\Observers;

use App\Models\Announcement;
use App\Services\TamuNotifikasiService;

/**
 * AnnouncementObserver — memicu notifikasi Portal Karyawan saat
 * pengumuman dipublikasikan, dibatasi pada target bidangnya.
 */
class AnnouncementObserver
{
    public function __construct(protected TamuNotifikasiService $notifikasi) {}

    public function created(Announcement $announcement): void
    {
        if ($announcement->is_published) {
            $this->notifikasi->kirimPengumuman($announcement);
        }
    }

    public function updated(Announcement $announcement): void
    {
        if ($announcement->is_published
            && $announcement->wasChanged(['is_published', 'target_publication', 'department_id'])) {
            $this->notifikasi->kirimPengumuman($announcement);
        }
    }
}
