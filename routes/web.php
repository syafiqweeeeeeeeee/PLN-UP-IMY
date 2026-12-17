<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\GalleryController;
use App\Http\Controllers\Admin\NewsController;
use App\Models\Gallery;
use App\Models\News;

Route::get('/', [HomeController::class, 'index'])->name('home');

// ============================================================
// REGISTRASI TAMU (Guest Book) — publik, tanpa auth.
// Form KTP disimpan ke storage/app/public/ktp via TamuController.
// Catatan: didefinisikan SEBELUM wildcard /layanan/{slug} agar
// tidak tertangkap sebagai slug detail layanan.
// ============================================================
Route::get('/layanan/form-registrasi-tamu', [\App\Http\Controllers\TamuController::class, 'create'])->name('layanan.registrasi-tamu');
// Throttle 10 kiriman/menit per IP: form publik + unggah berkas wajib
// adalah target spam termudah (memenuhi tabel tamus & disk privat).
Route::post('/layanan/form-registrasi-tamu', [\App\Http\Controllers\TamuController::class, 'store'])
    ->middleware('throttle:10,1')
    ->name('layanan.registrasi-tamu.store');
// Hapus berkas pendukung sementara (tombol "Hapus" pada preview form).
Route::post('/layanan/form-registrasi-tamu/dokumen-sementara/hapus', [\App\Http\Controllers\TamuController::class, 'hapusDokumenSementara'])
    ->middleware('throttle:30,1')
    ->name('layanan.registrasi-tamu.hapus-dokumen-sementara');

// API DEPENDENT DROPDOWN registrasi tamu (publik, tanpa auth — sama
// seperti halaman form registrasi-nya):
//   1. /api/get-jabatan?bidang_id  -> jabatan milik bidang (3 level tamu)
//   2. /api/get-karyawan?jabatan_id -> karyawan aktif pada jabatan itu
//   3. /api/get-pegawai (LEGACY, berbasis nama) -> dipertahankan untuk
//      kompatibilitas klien lama.
// Throttle per IP agar daftar pegawai tidak bisa di-scrape massal.
Route::get('/api/get-jabatan', [\App\Http\Controllers\GuestRegistrationController::class, 'getJabatanByBidang'])
    ->middleware('throttle:60,1')
    ->name('api.get-jabatan');
Route::get('/api/get-karyawan', [\App\Http\Controllers\GuestRegistrationController::class, 'getKaryawanByJabatan'])
    ->middleware('throttle:60,1')
    ->name('api.get-karyawan');
Route::get('/api/get-pegawai', [\App\Http\Controllers\GuestRegistrationController::class, 'getPegawai'])
    ->middleware('throttle:60,1')
    ->name('api.get-pegawai');

Route::get('/tentang-kami/sejarah', [HomeController::class, 'sejarah'])->name('sejarah');
Route::get('/tentang-kami/visi-misi', [HomeController::class, 'visiMisi'])->name('visi-misi');
Route::get('/tentang-kami/profil-perusahaan', [HomeController::class, 'profilPerusahaan'])->name('profil-perusahaan');
Route::get('/tentang-kami/struktur-organisasi', function () {
    return view('tentang_kami.struktur_organisasi');
})->name('struktur-organisasi');
Route::get('/informasi/galeri', function () {
    // Query + pemetaan konten di-cache per halaman (PublicPageCache,
    // TTL 10 menit + flush saat galeri diubah admin) agar halaman statis
    // ini tidak query database di setiap kunjungan.
    [$galleries, $galleryData] = App\Services\PublicPageCache::remember(
        'galeri.page.'.request()->query('page', 1),
        function () {
            $galleries = Gallery::published()
                ->latest('tanggal_kegiatan')
                ->orderByDesc('id')
                ->paginate(9);

            $galleryData = $galleries->getCollection()
                ->map(fn ($g) => [
                    'src'      => $g->image_url,
                    'title'    => $g->judul,
                    'date'     => $g->tanggal_kegiatan->translatedFormat('d F Y'),
                    'desc'     => $g->deskripsi ?? '',
                    'kategori' => strtolower($g->kategori),
                ])
                ->values();

            return [$galleries, $galleryData];
        }
    );

    return view('informasi.galeri', compact('galleries', 'galleryData'));
})->name('galeri');

Route::get('/informasi/berita', function () {
    // Cache per halaman: listing berita hanya membaca DB saat cache
    // hangus (TTL 10 menit / flush saat konten berubah).
    $news = App\Services\PublicPageCache::remember(
        'berita.page.'.request()->query('page', 1),
        fn () => News::where('is_published', true)
            ->forPublic()
            ->latest('published_at')
            ->paginate(9)
    );
    return view('informasi.berita', compact('news'));
})->name('berita');

Route::get('/informasi/berita/{slug}', function ($slug) {
    // firstOrFail tetap dijalankan setiap request (404 tidak boleh
    // datang dari cache basi); hanya data berita + terkait yang di-cache.
    News::where('slug', $slug)->where('is_published', true)->forPublic()->firstOrFail();

    [$news, $related] = App\Services\PublicPageCache::remember('berita.detail.'.$slug, function () use ($slug) {
        $news = News::where('slug', $slug)->where('is_published', true)->forPublic()->firstOrFail();
        $related = News::where('is_published', true)
            ->forPublic()
            ->where('id', '!=', $news->id)
            ->where('category', $news->category)
            ->latest()
            ->take(3)
            ->get();

        return [$news, $related];
    });
    return view('informasi.berita_detail', compact('news', 'related'));
})->name('berita.detail');

Route::get('/informasi/pengumuman', function () {
    // Landing page PUBLIK: data scoping per bidang TIDAK berlaku —
    // konten dikurasi target_publication ('public'/'all'), bukan bidang
    // pengunjung. Global scope dinonaktifkan eksplisit di sini.
    // Cache per halaman (PublicPageCache) — flush saat pengumuman diubah.
    $pengumuman = App\Services\PublicPageCache::remember(
        'pengumuman.page.'.request()->query('page', 1),
        fn () => App\Models\Announcement::withoutGlobalScope(App\Models\Scopes\ScopedToUserDepartment::class)
            ->where('is_published', true)
            ->forPublic()
            ->latest('published_at')
            ->paginate(8)
    );

    return view('informasi.pengumuman', compact('pengumuman'));
})->name('pengumuman');

Route::get('/informasi/pengumuman/{slug}', function ($slug) {
    // Cek keberadaan slug dulu setiap request (404 tidak dari cache basi),
    // lalu data detail + terkait di-cache.
    App\Models\Announcement::withoutGlobalScope(App\Models\Scopes\ScopedToUserDepartment::class)
        ->where('slug', $slug)
        ->where('is_published', true)
        ->forPublic()
        ->firstOrFail();

    [$pengumuman, $related] = App\Services\PublicPageCache::remember('pengumuman.detail.'.$slug, function () use ($slug) {
        $pengumuman = App\Models\Announcement::withoutGlobalScope(App\Models\Scopes\ScopedToUserDepartment::class)
            ->where('slug', $slug)
            ->where('is_published', true)
            ->forPublic()
            ->firstOrFail();

        $related = App\Models\Announcement::withoutGlobalScope(App\Models\Scopes\ScopedToUserDepartment::class)
            ->where('is_published', true)
            ->forPublic()
            ->where('id', '!=', $pengumuman->id)
            ->where('category', $pengumuman->category)
            ->latest('published_at')
            ->take(3)
            ->get();

        return [$pengumuman, $related];
    });

    return view('informasi.pengumuman_detail', compact('pengumuman', 'related'));
})->name('pengumuman.detail');

Route::get('/informasi/layanan', function () {
    return view('informasi.layanan');
})->name('informasi.layanan');

Route::get('/layanan/faq', function () {
    return view('layanan.faq');
})->name('layanan.faq');

// ============================================================
// PORTAL KARYAWAN (Employee Portal)
// ------------------------------------------------------------
// Area internal terpisah dari panel admin. Seluruh halaman
// view-only; konten dibatasi auth + middleware karyawan.access
// (menolak role selain Karyawan murni).
// ============================================================
Route::middleware(['auth', 'karyawan.access'])->prefix('karyawan')->name('karyawan.')->group(function () {
    Route::get('/dashboard', [\App\Http\Controllers\Karyawan\PortalController::class, 'dashboard'])->name('dashboard');
    Route::get('/informasi', [\App\Http\Controllers\Karyawan\PortalController::class, 'informasi'])->name('informasi');
    Route::get('/informasi/{type}/{slug}', [\App\Http\Controllers\Karyawan\PortalController::class, 'informasiDetail'])
        ->where(['type' => 'berita|pengumuman'])
        ->name('informasi.detail');
    Route::get('/link', [\App\Http\Controllers\Karyawan\PortalController::class, 'link'])->name('link');

    // Kunjungan Tamu — daftar registrasi tamu yang menunjuk akun ini
    // sebagai "Orang yang Ditemui" (scoping nama akun login, view-only).
    // Tanpa permission:khusus — semua akun Karyawan boleh melihat tamu
    // yang datang menemui dirinya sendiri.
    Route::get('/kunjungan-tamu', [\App\Http\Controllers\Karyawan\PortalController::class, 'kunjunganTamu'])->name('kunjungan-tamu');
    // Aksi Setujui / Batalkan dari halaman Kunjungan Tamu — SATU pihak,
    // SATU kali (guard status "menunggu" + scoping nama akun di controller).
    Route::post('/kunjungan-tamu/{tamu}/verifikasi', [\App\Http\Controllers\Karyawan\PortalController::class, 'verifikasi'])
        ->name('kunjungan-tamu.verifikasi');
    // Dokumen pendukung tamu — hanya untuk tamu yang menunjuk akun ini
    // sebagai orang yang ditemui (dicek di TamuDocumentController).
    Route::get('/kunjungan-tamu/{tamu}/dokumen', [\App\Http\Controllers\TamuDocumentController::class, 'dokumenKaryawan'])
        ->name('kunjungan-tamu.dokumen');

    // Notifikasi kunjungan tamu (lonceng header portal).
    // Route statis "baca-semua" didaftarkan SEBELUM wildcard {notifikasi}
    // agar tidak tertangkap sebagai id notifikasi.
    Route::get('/notifikasi', [\App\Http\Controllers\Karyawan\NotifikasiController::class, 'index'])
        ->name('notifikasi.index');
    Route::post('/notifikasi/baca-semua', [\App\Http\Controllers\Karyawan\NotifikasiController::class, 'bacaSemua'])
        ->name('notifikasi.baca-semua');
    Route::post('/notifikasi/{notifikasi}/baca', [\App\Http\Controllers\Karyawan\NotifikasiController::class, 'baca'])
        ->name('notifikasi.baca');

    // Profil — satu-satunya bagian yang bisa diubah karyawan
    Route::get('/profil', [\App\Http\Controllers\Karyawan\PortalController::class, 'profil'])->name('profil');
    Route::put('/profil', [\App\Http\Controllers\Karyawan\PortalController::class, 'updateProfil'])->name('profil.update');    // --- Berita ---
    // Catatan urutan: route statis (create) WAJIB didaftarkan sebelum
    // wildcard show (berita/{news}), kalau tidak "create" tertangkap
    // binding {news} → 404 (pola sama dengan grup admin/news).
    Route::middleware('permission:news.create')->group(function () {
        Route::get('/berita/create', [\App\Http\Controllers\Karyawan\NewsController::class, 'create'])->name('news.create');
        Route::post('/berita', [\App\Http\Controllers\Karyawan\NewsController::class, 'store'])->name('news.store');
    });
    Route::middleware('permission:news.view')->group(function () {
        Route::get('/berita', [\App\Http\Controllers\Karyawan\NewsController::class, 'index'])->name('news.index');
        Route::get('/berita/{news}', [\App\Http\Controllers\Karyawan\NewsController::class, 'show'])->name('news.show');
    });
    Route::middleware('permission:news.edit')->group(function () {
        Route::get('/berita/{news}/edit', [\App\Http\Controllers\Karyawan\NewsController::class, 'edit'])->name('news.edit');
        Route::put('/berita/{news}', [\App\Http\Controllers\Karyawan\NewsController::class, 'update'])->name('news.update');
    });
    Route::middleware('permission:news.delete')->group(function () {
        Route::delete('/berita/{news}', [\App\Http\Controllers\Karyawan\NewsController::class, 'destroy'])->name('news.destroy');
    });
    Route::middleware('permission:news.publish')->group(function () {
        Route::post('/berita/{news}/publish', [\App\Http\Controllers\Karyawan\NewsController::class, 'togglePublish'])->name('news.publish');
    });

    // --- Pengumuman ---
    // Urutan sama dengan berita: statis (create) sebelum wildcard {announcement}.
    Route::middleware('permission:announcements.create')->group(function () {
        Route::get('/pengumuman/create', [\App\Http\Controllers\Karyawan\AnnouncementController::class, 'create'])->name('announcements.create');
        Route::post('/pengumuman', [\App\Http\Controllers\Karyawan\AnnouncementController::class, 'store'])->name('announcements.store');
    });
    Route::middleware('permission:announcements.view')->group(function () {
        Route::get('/pengumuman', [\App\Http\Controllers\Karyawan\AnnouncementController::class, 'index'])->name('announcements.index');
        Route::get('/pengumuman/{announcement}', [\App\Http\Controllers\Karyawan\AnnouncementController::class, 'show'])->name('announcements.show');
    });
    Route::middleware('permission:announcements.edit')->group(function () {
        Route::get('/pengumuman/{announcement}/edit', [\App\Http\Controllers\Karyawan\AnnouncementController::class, 'edit'])->name('announcements.edit');
        Route::put('/pengumuman/{announcement}', [\App\Http\Controllers\Karyawan\AnnouncementController::class, 'update'])->name('announcements.update');
    });
    Route::middleware('permission:announcements.delete')->group(function () {
        Route::delete('/pengumuman/{announcement}', [\App\Http\Controllers\Karyawan\AnnouncementController::class, 'destroy'])->name('announcements.destroy');
    });
    Route::middleware('permission:announcements.publish')->group(function () {
        Route::post('/pengumuman/{announcement}/publish', [\App\Http\Controllers\Karyawan\AnnouncementController::class, 'togglePublish'])->name('announcements.publish');
    });

    // --- Galeri ---
    // Urutan sama: statis (create) sebelum wildcard {galeri}.
    Route::middleware('permission:galleries.view')->group(function () {
        Route::get('/galeri', [\App\Http\Controllers\Karyawan\GalleryController::class, 'index'])->name('galeri.index');
    });
    Route::middleware('permission:galleries.create')->group(function () {
        Route::get('/galeri/create', [\App\Http\Controllers\Karyawan\GalleryController::class, 'create'])->name('galeri.create');
        Route::post('/galeri', [\App\Http\Controllers\Karyawan\GalleryController::class, 'store'])->name('galeri.store');
    });
    Route::middleware('permission:galleries.edit')->group(function () {
        Route::get('/galeri/{galeri}/edit', [\App\Http\Controllers\Karyawan\GalleryController::class, 'edit'])->name('galeri.edit');
        Route::put('/galeri/{galeri}', [\App\Http\Controllers\Karyawan\GalleryController::class, 'update'])->name('galeri.update');
        Route::patch('/galeri/{galeri}/toggle-status', [\App\Http\Controllers\Karyawan\GalleryController::class, 'toggleStatus'])->name('galeri.toggle-status');
    });
    Route::middleware('permission:galleries.delete')->group(function () {
        Route::delete('/galeri/{galeri}', [\App\Http\Controllers\Karyawan\GalleryController::class, 'destroy'])->name('galeri.destroy');
    });

    // --- Data Tamu (Guest Book) ---
    // Konteks KARYAWAN: controller yang SAMA dengan admin (subclass
    // App\Http\Controllers\Karyawan\TamuController) — logic/validasi
    // reuse penuh, hanya layout & route tujuan yang berbeda. Gate per
    // aksi tetap permission tamu.* (tampilan pakai @can di view).
    Route::middleware('permission:tamu.view')->group(function () {
        Route::get('/data-tamu', [\App\Http\Controllers\Karyawan\TamuController::class, 'index'])->name('tamu.index');
        Route::get('/data-tamu/{tamu}/dokumen', [\App\Http\Controllers\TamuDocumentController::class, 'dokumen'])
            ->name('tamu.dokumen');
    });
    Route::middleware('permission:tamu.create')->group(function () {
        Route::post('/data-tamu', [\App\Http\Controllers\Karyawan\TamuController::class, 'store'])->name('tamu.store');
    });
    Route::middleware('permission:tamu.edit')->group(function () {
        Route::put('/data-tamu/{tamu}', [\App\Http\Controllers\Karyawan\TamuController::class, 'update'])->name('tamu.update');
    });
    Route::middleware('permission:tamu.checkout')->group(function () {
        // Check-in front office (tamu tiba) — prasyarat check-out.
        // Param {id} (bukan {tamu}) sengaja: TANPA route model binding,
        // sehingga ID invalid diproses controller via Tamu::find($id)
        // dan dibalas pesan ramah, bukan exception "No query results...".
        Route::patch('/data-tamu/{id}/checkin', [\App\Http\Controllers\Karyawan\TamuController::class, 'checkin'])->name('tamu.checkin');
        Route::patch('/data-tamu/{id}/checkout', [\App\Http\Controllers\Karyawan\TamuController::class, 'checkout'])->name('tamu.checkout');
        Route::post('/data-tamu/{tamu}/verifikasi', [\App\Http\Controllers\Karyawan\TamuController::class, 'verifikasi'])->name('tamu.verifikasi');
    });
    Route::middleware('permission:tamu.delete')->group(function () {
        Route::delete('/data-tamu/{tamu}', [\App\Http\Controllers\Karyawan\TamuController::class, 'destroy'])->name('tamu.destroy');
    });

    // --- Hari Libur ---
    // Konteks PORTAL KARYAWAN: controller turunan Admin\HariLiburController,
    // view karyawan/hari-libur/index (layout Portal Karyawan). Gate per aksi
    // tetap permission hari_libur.*.
    Route::middleware('permission:hari_libur.view')->group(function () {
        Route::get('/hari-libur', [\App\Http\Controllers\Karyawan\HariLiburController::class, 'index'])->name('hari-libur.index');
    });
    Route::middleware('permission:hari_libur.create')->group(function () {
        Route::post('/hari-libur', [\App\Http\Controllers\Karyawan\HariLiburController::class, 'store'])->name('hari-libur.store');
    });
    Route::middleware('permission:hari_libur.edit')->group(function () {
        Route::put('/hari-libur/{hariLibur}', [\App\Http\Controllers\Karyawan\HariLiburController::class, 'update'])->name('hari-libur.update');
    });
    Route::middleware('permission:hari_libur.delete')->group(function () {
        Route::delete('/hari-libur/{hariLibur}', [\App\Http\Controllers\Karyawan\HariLiburController::class, 'destroy'])->name('hari-libur.destroy');
    });

    // --- Pengguna ---
    // Konteks PORTAL KARYAWAN: controller turunan Admin\UserController,
    // view karyawan/users/* (layout Portal Karyawan). Gate per aksi tetap
    // permission users.* (show terbuka seperti admin.users.show).
    Route::middleware('permission:users.view')->group(function () {
        Route::get('/pengguna', [\App\Http\Controllers\Karyawan\UserController::class, 'index'])->name('users.index');
    });
    // Route statis create/store WAJIB di atas wildcard pengguna/{user}.
    Route::middleware('permission:users.create')->group(function () {
        Route::get('/pengguna/create', [\App\Http\Controllers\Karyawan\UserController::class, 'create'])->name('users.create');
        Route::post('/pengguna', [\App\Http\Controllers\Karyawan\UserController::class, 'store'])->name('users.store');
    });
    Route::get('/pengguna/{user}', [\App\Http\Controllers\Karyawan\UserController::class, 'show'])
        ->whereNumber('user')->name('users.show');
    Route::middleware('can:users.edit:self')->group(function () {
        Route::get('/pengguna/{user}/edit', [\App\Http\Controllers\Karyawan\UserController::class, 'edit'])
            ->whereNumber('user')->name('users.edit');
        Route::put('/pengguna/{user}', [\App\Http\Controllers\Karyawan\UserController::class, 'update'])
            ->whereNumber('user')->name('users.update');
        Route::put('/pengguna/{user}/kepegawaian', [\App\Http\Controllers\Admin\EmployeeProfileController::class, 'update'])
            ->whereNumber('user')->name('users.kepegawaian.update');
    });
    Route::middleware('permission:karyawan_data.view')->group(function () {
        Route::get('/karyawan-lookup', [\App\Http\Controllers\Admin\EmployeeProfileController::class, 'karyawanLookup'])
            ->name('users.karyawan-lookup');
    });
    Route::middleware('permission:users.edit')->group(function () {
        Route::patch('/pengguna/{user}/toggle-status', [\App\Http\Controllers\Karyawan\UserController::class, 'toggleStatus'])
            ->whereNumber('user')->name('users.toggle-status');
    });
    Route::middleware('permission:user.reset-password')->group(function () {
        Route::patch('/pengguna/{user}/reset-password', [\App\Http\Controllers\Karyawan\UserController::class, 'resetPassword'])
            ->whereNumber('user')->name('users.reset-password');
    });
    Route::middleware('permission:users.delete')->group(function () {
        Route::delete('/pengguna/{user}', [\App\Http\Controllers\Karyawan\UserController::class, 'destroy'])
            ->whereNumber('user')->name('users.destroy');
    });

    // --- Link Kerja ---
    // Konteks PORTAL KARYAWAN: controller turunan Admin\WorkLinkController,
    // view karyawan/work_links/* (layout Portal Karyawan). Gate per aksi
    // tetap permission work_links.*; guard bidang tetap di controller.
    Route::middleware('permission:work_links.view')->group(function () {
        Route::get('/link-kerja', [\App\Http\Controllers\Karyawan\WorkLinkController::class, 'index'])->name('work-links.index');
    });
    Route::middleware('permission:work_links.create')->group(function () {
        Route::get('/link-kerja/create', [\App\Http\Controllers\Karyawan\WorkLinkController::class, 'create'])->name('work-links.create');
        Route::post('/link-kerja', [\App\Http\Controllers\Karyawan\WorkLinkController::class, 'store'])->name('work-links.store');
    });
    Route::middleware('permission:work_links.edit')->group(function () {
        Route::get('/link-kerja/{work_link}/edit', [\App\Http\Controllers\Karyawan\WorkLinkController::class, 'edit'])->name('work-links.edit');
        Route::put('/link-kerja/{work_link}', [\App\Http\Controllers\Karyawan\WorkLinkController::class, 'update'])->name('work-links.update');
        Route::patch('/link-kerja/{work_link}/toggle-status', [\App\Http\Controllers\Karyawan\WorkLinkController::class, 'toggleStatus'])->name('work-links.toggle-status');
    });
    Route::middleware('permission:work_links.delete')->group(function () {
        Route::delete('/link-kerja/{work_link}', [\App\Http\Controllers\Karyawan\WorkLinkController::class, 'destroy'])->name('work-links.destroy');
    });

    // --- Data Karyawan ---
    // Konteks PORTAL KARYAWAN: controller turunan Admin\DataKaryawanController,
    // view karyawan/data-karyawan/* (layout Portal Karyawan). Gate per aksi
    // tetap permission karyawan_data.*; route statis di atas wildcard.
    Route::middleware('permission:karyawan_data.view')->group(function () {
        Route::get('/data-karyawan', [\App\Http\Controllers\Karyawan\DataKaryawanController::class, 'index'])->name('karyawan_data.index');
        Route::get('/data-karyawan/export', [\App\Http\Controllers\Karyawan\DataKaryawanController::class, 'export'])->name('karyawan_data.export');
    });
    Route::middleware('permission:karyawan_data.create')->group(function () {
        Route::get('/data-karyawan/create', [\App\Http\Controllers\Karyawan\DataKaryawanController::class, 'create'])->name('karyawan_data.create');
        Route::post('/data-karyawan', [\App\Http\Controllers\Karyawan\DataKaryawanController::class, 'store'])->name('karyawan_data.store');
        Route::get('/data-karyawan/template', [\App\Http\Controllers\Karyawan\DataKaryawanController::class, 'template'])->name('karyawan_data.template');
        Route::post('/data-karyawan/import', [\App\Http\Controllers\Karyawan\DataKaryawanController::class, 'import'])->name('karyawan_data.import');
    });
    Route::middleware('permission:karyawan_data.view')->group(function () {
        Route::get('/data-karyawan/{karyawan}', [\App\Http\Controllers\Karyawan\DataKaryawanController::class, 'show'])
            ->whereNumber('karyawan')->name('karyawan_data.show');
    });
    Route::middleware('permission:karyawan_data.edit')->group(function () {
        Route::get('/data-karyawan/map-master', [\App\Http\Controllers\Karyawan\DataKaryawanController::class, 'mapMasterPreview'])
            ->name('karyawan_data.map-master-preview');
        Route::post('/data-karyawan/map-master', [\App\Http\Controllers\Karyawan\DataKaryawanController::class, 'mapMaster'])
            ->name('karyawan_data.map-master');
        Route::get('/data-karyawan/{karyawan}/edit', [\App\Http\Controllers\Karyawan\DataKaryawanController::class, 'edit'])
            ->whereNumber('karyawan')->name('karyawan_data.edit');
        Route::put('/data-karyawan/{karyawan}', [\App\Http\Controllers\Karyawan\DataKaryawanController::class, 'update'])
            ->whereNumber('karyawan')->name('karyawan_data.update');
        Route::post('/data-karyawan/{karyawan}/status', [\App\Http\Controllers\Karyawan\DataKaryawanController::class, 'toggleStatus'])
            ->whereNumber('karyawan')->name('karyawan_data.toggle-status');
    });
    Route::middleware('permission:karyawan_data.delete')->group(function () {
        Route::delete('/data-karyawan/{karyawan}', [\App\Http\Controllers\Karyawan\DataKaryawanController::class, 'destroy'])
            ->whereNumber('karyawan')->name('karyawan_data.destroy');
    });
    Route::middleware('permission:users.create')->group(function () {
        Route::post('/data-karyawan/{karyawan}/register-account', [\App\Http\Controllers\Karyawan\DataKaryawanController::class, 'registerAccount'])
            ->whereNumber('karyawan')->name('karyawan_data.register-account');
    });
});

// Admin Dashboard
// Register: tidak ada pendaftaran mandiri — arahkan ke halaman login admin
Route::get('/register', function () {
    return redirect()->route('login');
})->name('register');

// Login
Route::get('/admin/login', [\App\Http\Controllers\Auth\LoginController::class, 'showLoginForm'])->name('login');
Route::post('/admin/login', [\App\Http\Controllers\Auth\LoginController::class, 'login']);
Route::post('/admin/logout', [\App\Http\Controllers\Auth\LoginController::class, 'logout'])->name('logout');

// Ganti Password Wajib — akun yang password-nya direset admin
// (must_change_password) diarahkan ke sini oleh middleware must.password.
// Logout sengaja di luar middleware agar user tetap bisa keluar.
Route::middleware(['auth', 'must.password'])->group(function () {
    Route::get('/account/password/notice', [\App\Http\Controllers\Auth\ChangePasswordController::class, 'notice'])->name('account.password-notice');
    Route::get('/account/password/change', [\App\Http\Controllers\Auth\ChangePasswordController::class, 'form'])->name('account.password-form');
    Route::post('/account/password/change', [\App\Http\Controllers\Auth\ChangePasswordController::class, 'update'])->name('account.password-update');
});

// Admin Dashboard
Route::middleware(['auth', 'admin.access'])->group(function () {
    Route::prefix('admin')->name('admin.')->group(function () {
        Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

        // Global Search dari Dashboard (pencarian lintas modul —
        // jangan sampai tertangkap wildcard {news}/{user} dsb.,
        // karena itu didaftarkan langsung setelah /dashboard).
        // URI sengaja DIBEDA dari AdminSearchController (topbar, /admin/search)
        // karena dua route dengan URI yang sama tidak bisa hidup berdampingan.
        Route::get('/cari', [DashboardController::class, 'globalSearch'])
            ->name('global-search');

        // CRUD Pengguna — gate per aksi. `show` sengaja terbuka (profil saya di topbar).
        // Aksi tulis (create/store, toggle-status, reset-password, destroy)
        // didaftarkan SEKALI di grup role.scope:super_admin di bawah agar
        // tidak ada definisi route duplikat yang saling menimpa.
        Route::middleware('permission:users.view')->group(function () {
            Route::get('users', [\App\Http\Controllers\Admin\UserController::class, 'index'])->name('users.index');
        });
        // Route statis create/store WAJIB di atas wildcard users/{user}.
        Route::middleware(['role.scope:super_admin', 'permission:users.create'])->group(function () {
            Route::get('users/create', [\App\Http\Controllers\Admin\UserController::class, 'create'])->name('users.create');
            Route::post('users', [\App\Http\Controllers\Admin\UserController::class, 'store'])->name('users.store');
        });
        Route::get('users/{user}', [\App\Http\Controllers\Admin\UserController::class, 'show'])->name('users.show');
        // Edit Pengguna + Direct Permission (hak akses per akun).
        // Pengecualian: user SELALU boleh mengedit profil milik sendiri
        // (auth()->id() == $user->id), meskipun role/tidak punya permission
        // users.edit secara penuh di App\Providers\AuthServiceProvider.
        Route::middleware('can:users.edit:self')->group(function () {
            Route::get('users/{user}/edit', [\App\Http\Controllers\Admin\UserController::class, 'edit'])->name('users.edit');
            Route::put('users/{user}', [\App\Http\Controllers\Admin\UserController::class, 'update'])->name('users.update');
        });

        // ============================================================
        // DATA KEPEGAWAIAN AKUN (tabel relasi employee_profiles).
        // Ditampilkan & diisi dari Detail Pengguna (ikon mata di Kelola
        // Pengguna):
        // - PUT users/{user}/kepegawaian → simpan/upsert profil
        //   kepegawaian milik akun; kebijakan mengikuti Edit Pengguna
        //   (gate users.edit:self — Super Admin boleh semua akun,
        //   lainnya hanya milik sendiri).
        // - GET karyawan-lookup → prefill form "Muat dari NID" dari
        //   MASTER karyawans (hasil impor Excel); dijaga
        //   permission karyawan_data.view karena membaca master HR.
        // SCOPING keamanan: endpoint ini TIDAK PERNAH mengubah master
        // karyawans — hanya menautkan karyawan_id lewat pencocokan NID.
        // URI lookup sengaja di luar prefix users/ agar TIDAK tertangkap
        // wildcard GET users/{user} (pola aman route statis dulu).
        // ============================================================
        Route::middleware('can:users.edit:self')->group(function () {
            Route::put('users/{user}/kepegawaian', [\App\Http\Controllers\Admin\EmployeeProfileController::class, 'update'])->whereNumber('user')->name('users.kepegawaian.update');
        });
        Route::middleware('permission:karyawan_data.view')->group(function () {
            Route::get('karyawan-lookup', [\App\Http\Controllers\Admin\EmployeeProfileController::class, 'karyawanLookup'])->name('users.karyawan-lookup');
        });

        // ============================================================
        // MANAJEMEN USER & ROLE — HANYA SUPER ADMIN (Sekretariat/Humas).
        // Admin Bidang dilarang mengelola akun/role lain.
        // ============================================================
        Route::middleware('role.scope:super_admin')->group(function () {
            Route::middleware('permission:users.edit')->group(function () {
                Route::patch('users/{user}/toggle-status', [\App\Http\Controllers\Admin\UserController::class, 'toggleStatus'])->name('users.toggle-status');
            });
            Route::middleware('permission:user.reset-password')->group(function () {
                Route::patch('users/{user}/reset-password', [\App\Http\Controllers\Admin\UserController::class, 'resetPassword'])->name('users.reset-password');
            });
            Route::middleware('permission:users.delete')->group(function () {
                Route::delete('users/{user}', [\App\Http\Controllers\Admin\UserController::class, 'destroy'])->name('users.destroy');
            });

            Route::middleware('permission:roles.view')->group(function () {
                Route::get('roles', [\App\Http\Controllers\Admin\RoleController::class, 'index'])->name('roles.index');
            });
            // Pembuatan role baru — dibatasi role yang punya permission roles.create
            Route::middleware('permission:roles.create')->group(function () {
                Route::get('roles/create', [\App\Http\Controllers\Admin\RoleController::class, 'create'])->name('roles.create');
                Route::post('roles', [\App\Http\Controllers\Admin\RoleController::class, 'store'])->name('roles.store');
            });
            Route::middleware('permission:roles.edit')->group(function () {
                Route::get('roles/{role}/edit', [\App\Http\Controllers\Admin\RoleController::class, 'edit'])->name('roles.edit');
                Route::put('roles/{role}', [\App\Http\Controllers\Admin\RoleController::class, 'update'])->name('roles.update');
                Route::put('/roles/{role}/toggle-status', [\App\Http\Controllers\Admin\RoleController::class, 'toggleStatus'])->name('roles.toggle-status');
            });            // REVISI: halaman "Kelola Permission" (GET & PUT
            // /roles/{role}/permissions) DIHAPUS — hak akses penuh via
            // matriks Tambah/Edit Role; store() kembali ke roles.index
            // dengan popup "Role berhasil dibuat.".

            Route::middleware('permission:roles.delete')->group(function () {
                Route::delete('roles/{role}', [\App\Http\Controllers\Admin\RoleController::class, 'destroy'])->name('roles.destroy');
            });
        });

        // Berita / News — gate per aksi
        // Catatan urutan: route statis (create) WAJIB didaftarkan sebelum
        // wildcard show (news/{news}), kalau tidak "create" tertangkap binding {news} → 404.
        Route::middleware('permission:news.view')->group(function () {
            Route::get('news', [NewsController::class, 'index'])->name('news.index');
        });
        Route::middleware('permission:news.create')->group(function () {
            Route::get('news/create', [NewsController::class, 'create'])->name('news.create');
            Route::post('news', [NewsController::class, 'store'])->name('news.store');
        });

        // Data Tamu (Guest Book) — gate per aksi.
        // role.scope:admin → semua admin (Super Admin & Admin Bidang);
        // akses final ditentukan permission tamu.* per role.
        Route::middleware('role.scope:admin')->group(function () {
            Route::middleware('permission:tamu.view')->group(function () {
                Route::get('tamu', [\App\Http\Controllers\Admin\TamuController::class, 'index'])->name('tamu.index');

                // Jadwal Tamu — kalender kunjungan per bulan (lihat
                // TamuController::jadwal). Gate tamu.view sama dengan index.
                Route::get('tamu/jadwal', [\App\Http\Controllers\Admin\TamuController::class, 'jadwal'])->name('tamu.jadwal');

                Route::get('tamu/print/{style?}', [\App\Http\Controllers\Admin\TamuController::class, 'print'])->name('tamu.print');

                // HALAMAN DETAIL (tamu/{tamu}/detail) DIHAPUS — seluruh
                // isinya kini di modal pop-up parsial admin.tamu.
                // detail-tamu-modal, dibuka dari baris tabel index.

                // Dokumen privat tamu (satu arsip ZIP) — disajikan dari disk
                // private, tidak bisa diakses via /storage. Wajib auth + tamu.view.
                Route::get('tamu/{tamu}/dokumen', [\App\Http\Controllers\TamuDocumentController::class, 'dokumen'])->name('tamu.dokumen');
            });
            Route::middleware('permission:tamu.create')->group(function () {
                Route::post('tamu', [\App\Http\Controllers\Admin\TamuController::class, 'store'])->name('tamu.store');
            });
            // Edit tamu = aksi .edit (matriks CRUD per ID Menu).
            Route::middleware('permission:tamu.edit')->group(function () {
                Route::put('tamu/{tamu}', [\App\Http\Controllers\Admin\TamuController::class, 'update'])->name('tamu.update');
            });
            Route::middleware('permission:tamu.checkout')->group(function () {
                // Check-in front office (tamu tiba) — prasyarat check-out,
                // satu gerbang dgn check-out karena sama-sama keputusan satpam.
                // Param {id} (bukan {tamu}) sengaja: TANPA route model
                // binding, supaya ID invalid diproses controller lewat
                // Tamu::find($id) + flash error, bukan exception
                // "No query results for model [App\Models\Tamu] ...".
                Route::patch('tamu/{id}/checkin', [\App\Http\Controllers\Admin\TamuController::class, 'checkin'])->name('tamu.checkin');
                Route::patch('tamu/{id}/checkout', [\App\Http\Controllers\Admin\TamuController::class, 'checkout'])->name('tamu.checkout');

                // Verifikasi kunjungan (setuju / tolak) — satu gate dengan
                // check-out karena keduanya keputusan front office.
                Route::post('tamu/{tamu}/verifikasi', [\App\Http\Controllers\Admin\TamuController::class, 'verifikasi'])->name('tamu.verifikasi');

                // Revisi status langsung dari daftar (modal verifikasi) —
                // status boleh berpindah bolak-balik (Disetujui <->
                // Dibatalkan) berulang kali.
                Route::post('tamu/{tamu}/approve', [\App\Http\Controllers\Admin\TamuController::class, 'approve'])->name('tamu.approve');
                Route::post('tamu/{tamu}/reject', [\App\Http\Controllers\Admin\TamuController::class, 'reject'])->name('tamu.reject');
            });
            Route::middleware('permission:tamu.delete')->group(function () {
                Route::delete('tamu/{tamu}', [\App\Http\Controllers\Admin\TamuController::class, 'destroy'])->name('tamu.destroy');
            });
        });

        // ============================================================
        // HARI LIBUR / TANGGAL MERAH — daftar tanggal yang DITOLAK pada
        // form registrasi tamu publik (validasi backend + blokir UI).
        // Modul Hari Libur — permission khusus hari_libur.* (ID Menu 13,
        // ikut matriks hak akses). TANPA fallback alias ke tamu.* —
        // akses modul ini hanya lewat centang manual hari_libur.*
        // di Tambah/Edit Role (tidak otomatis ikut dari tamu.*).
        // ============================================================
        Route::middleware('permission:hari_libur.view')->group(function () {
            Route::get('hari-libur', [\App\Http\Controllers\Admin\HariLiburController::class, 'index'])
                ->name('hari-libur.index');
        });
        Route::middleware('permission:hari_libur.create')->group(function () {
            Route::post('hari-libur', [\App\Http\Controllers\Admin\HariLiburController::class, 'store'])
                ->name('hari-libur.store');
        });
        Route::middleware('permission:hari_libur.edit')->group(function () {
            Route::put('hari-libur/{hariLibur}', [\App\Http\Controllers\Admin\HariLiburController::class, 'update'])
                ->name('hari-libur.update');
        });
        Route::middleware('permission:hari_libur.delete')->group(function () {
            Route::delete('hari-libur/{hariLibur}', [\App\Http\Controllers\Admin\HariLiburController::class, 'destroy'])
                ->name('hari-libur.destroy');
        });
        Route::middleware('permission:news.view')->group(function () {
            Route::get('news/{news}', [NewsController::class, 'show'])->name('news.show');
        });
        Route::middleware('permission:news.edit')->group(function () {
            Route::get('news/{news}/edit', [NewsController::class, 'edit'])->name('news.edit');
            Route::put('news/{news}', [NewsController::class, 'update'])->name('news.update');
        });
        Route::middleware('permission:news.publish')->group(function () {
            Route::post('/news/{news}/publish', [NewsController::class, 'togglePublish'])->name('news.publish');
        });
        Route::middleware('permission:news.delete')->group(function () {
            Route::delete('news/{news}', [NewsController::class, 'destroy'])->name('news.destroy');
        });

        // Galeri / Gallery — gate per aksi
        Route::middleware('permission:galleries.view')->group(function () {
            Route::get('galeri', [GalleryController::class, 'index'])->name('galeri.index');
        });
        Route::middleware('permission:galleries.create')->group(function () {
            Route::get('galeri/create', [GalleryController::class, 'create'])->name('galeri.create');
            Route::post('galeri', [GalleryController::class, 'store'])->name('galeri.store');
        });
        Route::middleware('permission:galleries.edit')->group(function () {
            Route::get('galeri/{galeri}/edit', [GalleryController::class, 'edit'])->name('galeri.edit');
            Route::put('galeri/{galeri}', [GalleryController::class, 'update'])->name('galeri.update');
            Route::patch('/galeri/{id}/toggle-status', [GalleryController::class, 'toggleStatus'])->name('galeri.toggle-status');
        });
        Route::middleware('permission:galleries.delete')->group(function () {
            Route::delete('galeri/{galeri}', [GalleryController::class, 'destroy'])->name('galeri.destroy');
        });

        // Pengumuman / Announcements — gate per aksi (urutan statis sebelum
        // wildcard, lihat catatan Berita). role.scope:admin → Super Admin
        // (penuh) & Admin Bidang (scoped bidangnya) — guard data di controller.
        Route::middleware('role.scope:admin')->group(function () {
            Route::middleware('permission:announcements.view')->group(function () {
                Route::get('announcements', [\App\Http\Controllers\Admin\AnnouncementController::class, 'index'])->name('announcements.index');
            });
            Route::middleware('permission:announcements.create')->group(function () {
                Route::get('announcements/create', [\App\Http\Controllers\Admin\AnnouncementController::class, 'create'])->name('announcements.create');
                Route::post('announcements', [\App\Http\Controllers\Admin\AnnouncementController::class, 'store'])->name('announcements.store');
            });
            Route::middleware('permission:announcements.view')->group(function () {
                Route::get('announcements/{announcement}', [\App\Http\Controllers\Admin\AnnouncementController::class, 'show'])->name('announcements.show');
            });
            Route::middleware('permission:announcements.edit')->group(function () {
                Route::get('announcements/{announcement}/edit', [\App\Http\Controllers\Admin\AnnouncementController::class, 'edit'])->name('announcements.edit');
                Route::put('announcements/{announcement}', [\App\Http\Controllers\Admin\AnnouncementController::class, 'update'])->name('announcements.update');
            });
            Route::middleware('permission:announcements.publish')->group(function () {
                Route::post('/announcements/{announcement}/publish', [\App\Http\Controllers\Admin\AnnouncementController::class, 'togglePublish'])->name('announcements.publish');
            });
            Route::middleware('permission:announcements.delete')->group(function () {
                Route::delete('announcements/{announcement}', [\App\Http\Controllers\Admin\AnnouncementController::class, 'destroy'])->name('announcements.destroy');
            });
        });

        // Manajemen Link Kerja (Portal Karyawan) — gate per aksi.
        // role.scope:admin → Super Admin (penuh) & Admin Bidang (scoped
        // bidangnya); guard data per-bidang ada di controller.
        Route::middleware('role.scope:admin')->group(function () {
            Route::middleware('permission:work_links.view')->group(function () {
                Route::get('work-links', [\App\Http\Controllers\Admin\WorkLinkController::class, 'index'])->name('work-links.index');
            });
            Route::middleware('permission:work_links.create')->group(function () {
                Route::get('work-links/create', [\App\Http\Controllers\Admin\WorkLinkController::class, 'create'])->name('work-links.create');
                Route::post('work-links', [\App\Http\Controllers\Admin\WorkLinkController::class, 'store'])->name('work-links.store');
            });
            Route::middleware('permission:work_links.edit')->group(function () {
                Route::get('work-links/{work_link}/edit', [\App\Http\Controllers\Admin\WorkLinkController::class, 'edit'])->name('work-links.edit');
                Route::put('work-links/{work_link}', [\App\Http\Controllers\Admin\WorkLinkController::class, 'update'])->name('work-links.update');
                Route::patch('work-links/{work_link}/toggle-status', [\App\Http\Controllers\Admin\WorkLinkController::class, 'toggleStatus'])->name('work-links.toggle-status');
            });
            Route::middleware('permission:work_links.delete')->group(function () {
                Route::delete('work-links/{work_link}', [\App\Http\Controllers\Admin\WorkLinkController::class, 'destroy'])->name('work-links.destroy');
            });
        });

        // Log Aktivitas — gate per aksi:
        // .view → halaman daftar log; .delete → hapus baris & bersihkan log.
        Route::middleware('permission:activity_logs.view')->group(function () {
            Route::get('activity-logs', [\App\Http\Controllers\Admin\ActivityLogController::class, 'index'])->name('activity-logs.index');
        });
        Route::middleware('permission:activity_logs.delete')->group(function () {
            Route::delete('activity-logs/{uuid}', [\App\Http\Controllers\Admin\ActivityLogController::class, 'destroy'])->name('activity-logs.destroy');
            Route::delete('activity-logs', [\App\Http\Controllers\Admin\ActivityLogController::class, 'clear'])->name('activity-logs.clear');
        });

        // ============================================================
        // DATA KARYAWAN (Master Data HR) — 24 kolom spesifikasi, NID
        // unik, ±300 baris. Otorisasi per aksi lewat permission
        // karyawan_data.* (terdaftar di PermissionSeeder; di luar
        // matriks admin — assign via Kelola Permission / Direct
        // Permission).
        // Catatan urutan: route statis (create/template/export) WAJIB
        // sebelum wildcard {karyawan} — pola sama dengan berita/tamu.
        // ============================================================
        Route::middleware('permission:karyawan_data.view')->group(function () {
            Route::get('data-karyawan', [\App\Http\Controllers\Admin\DataKaryawanController::class, 'index'])->name('karyawan_data.index');
            Route::get('data-karyawan/export', [\App\Http\Controllers\Admin\DataKaryawanController::class, 'export'])->name('karyawan_data.export');
            Route::get('data-karyawan/{karyawan}', [\App\Http\Controllers\Admin\DataKaryawanController::class, 'show'])->whereNumber('karyawan')->name('karyawan_data.show');
        });
        Route::middleware('permission:karyawan_data.create')->group(function () {
            Route::get('data-karyawan/create', [\App\Http\Controllers\Admin\DataKaryawanController::class, 'create'])->name('karyawan_data.create');
            Route::post('data-karyawan', [\App\Http\Controllers\Admin\DataKaryawanController::class, 'store'])->name('karyawan_data.store');
            Route::get('data-karyawan/template', [\App\Http\Controllers\Admin\DataKaryawanController::class, 'template'])->name('karyawan_data.template');
            Route::post('data-karyawan/import', [\App\Http\Controllers\Admin\DataKaryawanController::class, 'import'])->name('karyawan_data.import');
        });
        Route::middleware('permission:karyawan_data.edit')->group(function () {
            // FITUR "Petakan ke Master" — pratinjau (JSON, tanpa tulis) +
            // penerapan pemetaan massal bidang/jabatan. Route statis dulu
            // sebelum wildcard {karyawan}, pola sama dengan create/import.
            Route::get('data-karyawan/map-master', [\App\Http\Controllers\Admin\DataKaryawanController::class, 'mapMasterPreview'])
                ->name('karyawan_data.map-master-preview');
            Route::post('data-karyawan/map-master', [\App\Http\Controllers\Admin\DataKaryawanController::class, 'mapMaster'])
                ->name('karyawan_data.map-master');
            Route::get('data-karyawan/{karyawan}/edit', [\App\Http\Controllers\Admin\DataKaryawanController::class, 'edit'])->whereNumber('karyawan')->name('karyawan_data.edit');
            Route::put('data-karyawan/{karyawan}', [\App\Http\Controllers\Admin\DataKaryawanController::class, 'update'])->whereNumber('karyawan')->name('karyawan_data.update');
            // AKTIFKAN / NONAKTIFKAN — mengubah kolom `status` saja
            // (data karyawan TIDAK dihapus). Route statis berakhir dengan
            // "status" sehingga tidak bentrok dengan {karyawan} tunggal.
            Route::post('data-karyawan/{karyawan}/status', [\App\Http\Controllers\Admin\DataKaryawanController::class, 'toggleStatus'])
                ->whereNumber('karyawan')
                ->name('karyawan_data.toggle-status');
        });
        Route::middleware('permission:karyawan_data.delete')->group(function () {
            Route::delete('data-karyawan/{karyawan}', [\App\Http\Controllers\Admin\DataKaryawanController::class, 'destroy'])->whereNumber('karyawan')->name('karyawan_data.destroy');
        });

        // Daftarkan akun pengguna dari satu baris Data Karyawan.
        // Dijaga permission pengelolaan akun yang sudah ada (users.create)
        // — bukan sekadar tombol yang disembunyikan; akses langsung ke
        // endpoint tetap divalidasi backend (middleware + Gate).
        Route::middleware('permission:users.create')->group(function () {
            Route::post('data-karyawan/{karyawan}/register-account', [\App\Http\Controllers\Admin\DataKaryawanController::class, 'registerAccount'])
                ->whereNumber('karyawan')
                ->name('karyawan_data.register-account');
        });

        // ==========================================================
        // MASTER BIDANG & MASTER JABATAN (master data hierarki) —
        // bersebelahan dengan Data Karyawan di sidebar. Gate per aksi
        // lewat permission master_bidang.* / master_jabatan.*
        // (terdaftar di PermissionSeeder, di luar matriks admin —
        // assign via Kelola Permission / Direct Permission, pola sama
        // dengan karyawan_data.*). Tabel baru (bidangs/jabatans) —
        // kolom & data karyawans TIDAK diubah.
        // Catatan urutan: route statis (create) sebelum wildcard +
        // whereNumber — pola sama dengan data-karyawan.
        // ==========================================================
        Route::middleware('permission:master_bidang.view')->group(function () {
            Route::get('master-bidang', [\App\Http\Controllers\Admin\MasterBidangController::class, 'index'])
                ->name('master_bidang.index');
        });
        Route::middleware('permission:master_bidang.create')->group(function () {
            Route::get('master-bidang/create', [\App\Http\Controllers\Admin\MasterBidangController::class, 'create'])
                ->name('master_bidang.create');
            Route::post('master-bidang', [\App\Http\Controllers\Admin\MasterBidangController::class, 'store'])
                ->name('master_bidang.store');
        });
        Route::middleware('permission:master_bidang.view')->group(function () {
            Route::get('master-bidang/{bidang}', [\App\Http\Controllers\Admin\MasterBidangController::class, 'show'])
                ->whereNumber('bidang')->name('master_bidang.show');
        });
        Route::middleware('permission:master_bidang.edit')->group(function () {
            // FITUR "Petakan Kode Legacy" — pratinjau (JSON, tanpa tulis) +
            // penerapan pemetaan massal department_code/sub_department_code.
            // Route statis sebelum wildcard {bidang}, pola sama dengan create.
            Route::get('master-bidang/map-legacy-codes', [\App\Http\Controllers\Admin\MasterBidangController::class, 'mapLegacyCodesPreview'])
                ->name('master_bidang.map-legacy-preview');
            Route::post('master-bidang/map-legacy-codes', [\App\Http\Controllers\Admin\MasterBidangController::class, 'mapLegacyCodes'])
                ->name('master_bidang.map-legacy');
            Route::get('master-bidang/{bidang}/edit', [\App\Http\Controllers\Admin\MasterBidangController::class, 'edit'])
                ->whereNumber('bidang')->name('master_bidang.edit');
            Route::put('master-bidang/{bidang}', [\App\Http\Controllers\Admin\MasterBidangController::class, 'update'])
                ->whereNumber('bidang')->name('master_bidang.update');
        });
        Route::middleware('permission:master_bidang.delete')->group(function () {
            Route::delete('master-bidang/{bidang}', [\App\Http\Controllers\Admin\MasterBidangController::class, 'destroy'])
                ->whereNumber('bidang')->name('master_bidang.destroy');
        });

        Route::middleware('permission:master_jabatan.view')->group(function () {
            Route::get('master-jabatan', [\App\Http\Controllers\Admin\MasterJabatanController::class, 'index'])
                ->name('master_jabatan.index');
        });
        Route::middleware('permission:master_jabatan.create')->group(function () {
            Route::get('master-jabatan/create', [\App\Http\Controllers\Admin\MasterJabatanController::class, 'create'])
                ->name('master_jabatan.create');
            Route::post('master-jabatan', [\App\Http\Controllers\Admin\MasterJabatanController::class, 'store'])
                ->name('master_jabatan.store');
        });
        Route::middleware('permission:master_jabatan.view')->group(function () {
            Route::get('master-jabatan/{jabatan}', [\App\Http\Controllers\Admin\MasterJabatanController::class, 'show'])
                ->whereNumber('jabatan')->name('master_jabatan.show');
        });
        Route::middleware('permission:master_jabatan.edit')->group(function () {
            Route::get('master-jabatan/{jabatan}/edit', [\App\Http\Controllers\Admin\MasterJabatanController::class, 'edit'])
                ->whereNumber('jabatan')->name('master_jabatan.edit');
            Route::put('master-jabatan/{jabatan}', [\App\Http\Controllers\Admin\MasterJabatanController::class, 'update'])
                ->whereNumber('jabatan')->name('master_jabatan.update');
        });
        Route::middleware('permission:master_jabatan.delete')->group(function () {
            Route::delete('master-jabatan/{jabatan}', [\App\Http\Controllers\Admin\MasterJabatanController::class, 'destroy'])
                ->whereNumber('jabatan')->name('master_jabatan.destroy');
        });

        // Pengaturan Panel (tema, preferensi tampilan) — notifikasi &
        // akun tersimpan per user; email read-only, kata sandi via modal.
        Route::get('/settings', [\App\Http\Controllers\Admin\SettingsController::class, 'index'])->name('settings');
        Route::put('/settings/profile', [\App\Http\Controllers\Admin\SettingsController::class, 'updateProfile'])->name('settings.profile');
        Route::put('/settings/notifications', [\App\Http\Controllers\Admin\SettingsController::class, 'updateNotifications'])->name('settings.notifications');
        Route::put('/settings/password', [\App\Http\Controllers\Admin\SettingsController::class, 'updatePassword'])->name('settings.password');

        // Pencarian topbar (Ctrl+K / ikon kaca pembesar)
        Route::get('/search', \App\Http\Controllers\Admin\AdminSearchController::class)
            ->name('search');

        // Lonceng notifikasi topbar: poll JSON, tandai satu item dibaca,
        // tandai semua dibaca, + alias lama /seen.
        Route::get('/notifications/poll', [\App\Http\Controllers\Admin\NotificationController::class, 'poll'])->name('notifications.poll');
        Route::post('/notifications/read', [\App\Http\Controllers\Admin\NotificationController::class, 'read'])->name('notifications.read');
        Route::post('/notifications/read-all', [\App\Http\Controllers\Admin\NotificationController::class, 'readAll'])->name('notifications.read-all');
        Route::post('/notifications/seen', [\App\Http\Controllers\Admin\NotificationController::class, 'seen'])->name('notifications.seen');

    });
});

