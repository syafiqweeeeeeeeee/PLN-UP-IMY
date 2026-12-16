<?php

namespace App\Observers;

use App\Models\News;
use App\Services\TamuNotifikasiService;

/**
 * NewsObserver — memicu notifikasi Portal Karyawan saat berita
 * dipublikasikan (dibuat sebagai terbit atau berubah dari draft).
 */
class NewsObserver
{
    public function __construct(protected TamuNotifikasiService $notifikasi) {}

    public function created(News $news): void
    {
        if ($news->is_published) {
            $this->notifikasi->kirimBerita($news);
        }
    }

    public function updated(News $news): void
    {
        if ($news->is_published
            && $news->wasChanged(['is_published', 'target_publication'])) {
            $this->notifikasi->kirimBerita($news);
        }
    }
}
