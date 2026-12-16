<!-- ============================================================
     RESPONS PARTIAL untuk CLIENT-SIDE ROUTER (public/js/router.js)
     ------------------------------------------------------------
     Router admin mengirim header `X-Partial: 1` + XMLHttpRequest saat
     prefetch hover / klik navigasi. Bila header itu ada, server hanya
     membalas dokumen MINIMAL (judul + style halaman + isi konten) —
     sidebar, topbar, skrip & CSS CDN tidak di-render ulang sehingga
     perpindahan halaman admin jauh lebih ringan. Komposer Topbar
     juga di-skip atas dasar header yang sama (TopbarComposer).

     Script halaman (@@push('scripts')) ikut di dalam <main> agar
     router.js mengeksekusi ulang setelah swap (reexecuteScripts).
     ============================================================ -->
@if(request()->header('X-Partial') === '1' && request()->header('X-Requested-With') === 'XMLHttpRequest')
<!DOCTYPE html>
<html lang="id" class="{{ \App\Support\Theme::htmlClass(request()) }}" data-theme-pref="{{ \App\Support\Theme::preference(request()) }}" data-user-id="{{ auth()->id() }}">
    <head>
        <meta charset="utf-8">
        <title>@yield('title', 'Admin — Portal PLTU Indramayu')</title>
        @stack('styles')
    </head>
    <body class="admin-body" data-partial-content=".admin-content">
        <main class="admin-content" data-pt-animate>
            @yield('content')
            @stack('scripts')
        </main>
    </body>
</html>
@else
<!DOCTYPE html>
<html lang="id" class="{{ \App\Support\Theme::htmlClass(request()) }}" data-theme-pref="{{ \App\Support\Theme::preference(request()) }}" data-user-id="{{ auth()->id() }}">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1" />
        <meta name="description" content="Portal PLTU Indramayu — Dashboard Admin" />
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <title>@yield('title', 'Admin — Portal PLTU Indramayu')</title>

        @include('layouts.partials.theme-head')

        <link rel="icon" type="image/png" href="{{ asset('assets/images/logo-pln1.png') }}" />

        {{-- Font Awesome 6.3.0 — webfont CSS via cdnjs (pengganti Kit JS all.js,
             tanpa JS icon-replacement); non-blocking via media=print trick. --}}
        <link rel="preconnect" href="https://cdnjs.cloudflare.com" crossorigin>
        <link rel="stylesheet" media="print" onload="this.media='all'"
              href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.3.0/css/all.min.css" crossorigin="anonymous" referrerpolicy="no-referrer">
        <noscript>
            <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.3.0/css/all.min.css">
        </noscript>

        <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet" />

        <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet" />

        {{-- Cache-busting: versi ikut filemtime admin.css — setiap kali CSS
             diubah (mis. setelah pull), URL berubah → browser WAJIB unduh
             versi baru, tidak lagi memakai salinan lama dari cache. --}}
        {{-- Token & tema terpusat (light/dark) — dimuat SEBELUM css portal
             agar aturan `html.theme-dark` menang atas deklarasi terang. --}}
        <link href="{{ asset('css/theme.css') }}?v={{ @filemtime(public_path('css/theme.css')) }}" rel="stylesheet" />

        <link href="{{ asset('css/admin.css') }}?v={{ @filemtime(public_path('css/admin.css')) }}" rel="stylesheet" />

        {{-- Datepicker global (<x-date-picker />) — tampilan seragam dengan
             Form Registrasi Tamu. Dimuat setelah admin.css agar menang
             spesifisitas atas style input bawaan admin. --}}
        <link href="{{ asset('css/date-picker.css') }}?v={{ @filemtime(public_path('css/date-picker.css')) }}" rel="stylesheet" />

        <style>
            @keyframes pt-fade-slide-in {
                from { opacity: 0; transform: translateX(4px); }
                to   { opacity: 1; transform: none; }
            }
            /* transform AKHIR harus `none` (bukan translateX(0)): dengan
               fill-mode `both`, keyframe terakhir diremennan setelah animasi
               selesai — transform apa pun (termasuk translateX(0)) menciptakan
               containing block bagi descendant position:fixed, sehingga
               modal Bootstrap tergeser relatif area konten (di samping
               sidebar), bukan di tengah viewport. */
            
            .admin-content.pt-animating {
                animation: pt-fade-slide-in 0.06s ease-out both;
            }

            @media (prefers-reduced-motion: reduce) {
                .admin-content.pt-animating {
                    animation: none;
                }
            }
        </style>

        {{-- ============================================================
             SIDEBAR ACTIVE STATE OVERRIDE (Kuning PLN #FFE600)
             ------------------------------------------------------------
             - .active          : bg kuning transparan, teks+ikon kuning,
                                  penanda border-left 4px kuning.
             - Non-aktif & link dummy (#) : background transparan bersih.
             - Diletakkan SETELAH admin.css → menang override spesifisitas.
             ============================================================ --}}
        <style>
            /* ---- Menu non-aktif: bersih / transparan ---- */
            .sidebar-nav .sidebar-link:not(.active) {
                background: transparent;
                border-left: 4px solid transparent;
            }

            /* ---- Menu dummy (href="#"): jangan pernah menyala ---- */
            .sidebar-nav .sidebar-link[href="#"] {
                background: transparent !important;
                border-left: 4px solid transparent !important;
                color: rgba(255,255,255,0.75);
            }
            .sidebar-nav .sidebar-link[href="#"] .link-icon {
                color: rgba(255,255,255,0.55);
            }
            .sidebar-nav .sidebar-link[href="#"]:hover {
                background: rgba(255,255,255,0.06) !important;
                color: var(--pln-yellow, #FFE600);
                border-left-color: rgba(255,230,0,0.4) !important;
            }

            /* ---- Menu aktif: Kuning PLN #FFE600 (hanya 1 menu) ---- */
            .sidebar-nav .sidebar-link.active {
                background: rgba(255, 230, 0, 0.15);
                color: #FFE600;
                border-left: 4px solid #FFE600;
                font-weight: 600;
            }
            .sidebar-nav .sidebar-link.active .link-icon {
                color: #FFE600;
            }
            .sidebar-nav .sidebar-link.active .link-text {
                color: #FFE600;
            }
            .sidebar-nav .sidebar-link.active:hover {
                background: rgba(255, 230, 0, 0.15);
                border-left-color: #FFE600;
            }

            /* ---- Dark-mode emisi inline: petakan abu Tailwind umum ----
               Halaman admin memakai banyak warna abu inline (#1f2937,
               #374151, #6b7280, #9ca3af, #f9fafb, #f3f4f6, #f8fafc,
               #f1f5f9, #e5e7eb) di dalam blok push styles miliknya.
               Override di sini agar mode gelap akurat tanpa menyentuh
               setiap file. Khusus atribut style="..." perlu !important
               karena inline style menang atas specificity biasa. */
            html.theme-dark [style*="#1f2937"] { color: var(--ink-heading) !important; }
            html.theme-dark [style*="#374151"] { color: var(--ink-body) !important; }
            html.theme-dark [style*="#6b7280"] { color: var(--ink-muted) !important; }
            html.theme-dark [style*="#9ca3af"] { color: var(--ink-faint) !important; }
            html.theme-dark [style*="#f9fafb"] { background: var(--panel) !important; }
            html.theme-dark [style*="#f3f4f6"] { background: var(--panel) !important; }
            html.theme-dark [style*="#f8fafc"] { background: var(--panel) !important; }
            html.theme-dark [style*="#f1f5f9"] { background: var(--panel-2) !important; }
            html.theme-dark [style*="#e5e7eb"] { border-color: var(--line) !important; }

            /* Page-scoped dark tuning */
            html.theme-dark .settings-toast { background: var(--panel-2); color: var(--ink-heading); }
            html.theme-dark .news-empty-state h6,
            html.theme-dark .empty-state h6 { color: var(--ink-heading); }
            html.theme-dark .news-empty-state p,
            html.theme-dark .empty-state p { color: var(--ink-muted); }
            html.theme-dark .news-empty-state,
            html.theme-dark .empty-state { color: var(--ink-faint); }
            html.theme-dark .user-delete-dialog,
            html.theme-dark .announcement-delete-dialog,
            html.theme-dark .galeri-delete-dialog,
            html.theme-dark .role-delete-dialog,
            html.theme-dark .log-delete-dialog,
            html.theme-dark .news-delete-dialog { background: var(--bg-card); }
            html.theme-dark .user-delete-name,
            html.theme-dark .announcement-delete-name,
            html.theme-dark .galeri-delete-name,
            html.theme-dark .role-delete-name,
            html.theme-dark .log-delete-name,
            html.theme-dark .news-delete-title-preview { background: var(--panel); border-color: var(--line); color: var(--ink-heading); }
        </style>

        <style>
            .url-preview, .link-tooltip, #instantclick-bar, .status-bar, [id^="status-bar"], .preview-url {
                display: none !important;
                visibility: hidden !important;
                opacity: 0 !important;
                pointer-events: none !important;
            }
        </style>
 
        @stack('styles')
    </head>
    <body class="admin-body" data-partial-content=".admin-content">

        {{-- ============================================
             SIDEBAR OVERLAY (mobile)
             ============================================ --}}
        <div class="sidebar-overlay" id="sidebarOverlay" onclick="toggleSidebar()"></div>

        {{-- ============================================
             SIDEBAR
             ============================================ --}}
        <aside class="admin-sidebar" id="adminSidebar">
            <div class="sidebar-brand">
                <img
                    src="{{ asset('assets/images/logo-pln.png') }}"
                    alt="Logo PLN"
                    class="sidebar-brand-img"
                    width="158" height="42"
                    onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';"
                />
                <div class="sidebar-brand-text d-none">
                    Portal PLTU Indramayu
                    <small>Admin Panel</small>
                </div>
            </div>

            <nav class="sidebar-nav" id="sidebarNav">
                @php
                    /* ===== RBAC — SEMUA menu dikendalikan PERMISSION =====
                       REVISI: pengecekan hardcode role (mis. @if($user->role
                       == 'Admin SDM')) DIHAPUS. Menu hanya tampil bila role
                       pengguna punya permission '[menu_name].view' (dicek
                       @can). Admin Bidang otomatis hanya melihat menu
                       relevan karena PermissionSeeder tidak memberikan
                       permission menu sensitif padanya. */
                    $authUserSidebar = auth()->user();
                @endphp

                {{-- ===== MENU UTAMA ===== --}}
                <div class="sidebar-section-label">Menu Utama</div>

                @can('dashboard.view')
                <a href="{{ route('admin.dashboard') }}"
                   class="sidebar-link @if(request()->routeIs('admin.dashboard')) active @endif"
                    <span class="link-icon"><i class="fas fa-th-large"></i></span>
                    <span class="link-text">Dashboard</span>
                </a>
                @endcan

                @can('news.view')
                <a href="{{ route('admin.news.index') }}"
                   class="sidebar-link @if(request()->routeIs('admin.news.*')) active @endif"
                    <span class="link-icon"><i class="fas fa-newspaper"></i></span>
                    <span class="link-text">Berita</span>
                </a>
                @endcan

                @can('tamu.view')
                <a href="{{ route('admin.tamu.index') }}"
                   class="sidebar-link @if(request()->routeIs('admin.tamu.*')) active @endif"
                    <span class="link-icon"><i class="fas fa-id-card"></i></span>
                    <span class="link-text">Data Tamu</span>
                </a>
                @endcan

                {{-- Hari Libur — permission khusus hari_libur.* (ID Menu 13,
                     matriks hak akses Tambah/Edit Role). TANPA fallback ke
                     tamu.* — menu hanya muncul jika dicentang manual. --}}
                @can('hari_libur.view')
                <a href="{{ route('admin.hari-libur.index') }}"
                   class="sidebar-link @if(request()->routeIs('admin.hari-libur.*')) active @endif"
                    <span class="link-icon"><i class="fas fa-calendar-xmark"></i></span>
                    <span class="link-text">Hari Libur</span>
                </a>
                @endcan

                @can('announcements.view')
                <a href="{{ route('admin.announcements.index') }}"
                   class="sidebar-link @if(request()->routeIs('admin.announcements.*')) active @endif"
                    <span class="link-icon"><i class="fas fa-bullhorn"></i></span>
                    {{-- Label kosmetik saja — kontrol akses tetap dari permission. --}}
                    <span class="link-text">{{ $authUserSidebar?->isDepartmentAdmin() ? 'Pengumuman Internal' : 'Pengumuman' }}</span>
                </a>
                @endcan

                {{-- ===== MANAJEMEN =====
                     Label grup hanya tampil bila ada menu grup ini yang
                     berhak tampil (permission-based). --}}
                @canany(['users.view', 'galleries.view'])
                    <div class="sidebar-section-label">Manajemen</div>
                @endcanany

                @php
                    $viewedUser = request()->route('user');
                    $isOwnProfilePage = $viewedUser instanceof \App\Models\User
                        && auth()->check()
                        && $viewedUser->is(auth()->user());
                @endphp
                @can('users.view')
                <a href="{{ route('admin.users.index') }}"
                   class="sidebar-link @if(request()->routeIs('admin.users.*') && !($isOwnProfilePage ?? false)) active @endif"
                    <span class="link-icon"><i class="fas fa-users"></i></span>
                    <span class="link-text">Pengguna</span>
                </a>
                @endcan

                @can('galleries.view')
                <a href="{{ route('admin.galeri.index') }}"
                   class="sidebar-link @if(request()->routeIs('admin.galeri.*')) active @endif"
                    <span class="link-icon"><i class="fas fa-images"></i></span>
                    <span class="link-text">Galeri</span>
                </a>
                @endcan

                @can('work_links.view')
                <a href="{{ route('admin.work-links.index') }}"
                   class="sidebar-link @if(request()->routeIs('admin.work-links.*')) active @endif"
                    <span class="link-icon"><i class="fas fa-link"></i></span>
                    <span class="link-text">Link Kerja</span>
                </a>
                @endcan

                {{-- Data Karyawan — master data HR (24 kolom, NID unik).
                     Permission karyawan_data.* — matriks Tambah/Edit Role
                     maupun Kelola Permission / Direct Permission. --}}
                @can('karyawan_data.view')
                <a href="{{ route('admin.karyawan_data.index') }}"
                   class="sidebar-link @if(request()->routeIs('admin.karyawan_data.*')) active @endif"
                    <span class="link-icon"><i class="fas fa-users-gear"></i></span>
                    <span class="link-text">Data Karyawan</span>
                </a>
                @endcan

                {{-- Master Bidang & Master Jabatan — master data hierarki
                     (bidang induk → sub-bidang; jabatan per bidang +
                     parent). Permission master_bidang.* /
                     master_jabatan.* — matriks Tambah/Edit Role maupun
                     Kelola Permission / Direct Permission, pola sama
                     dengan karyawan_data.*. --}}
                @can('master_bidang.view')
                <a href="{{ route('admin.master_bidang.index') }}"
                   class="sidebar-link @if(request()->routeIs('admin.master_bidang.*')) active @endif"
                    <span class="link-icon"><i class="fas fa-sitemap"></i></span>
                    <span class="link-text">Master Bidang</span>
                </a>
                @endcan

                @can('master_jabatan.view')
                <a href="{{ route('admin.master_jabatan.index') }}"
                   class="sidebar-link @if(request()->routeIs('admin.master_jabatan.*')) active @endif"
                    <span class="link-icon"><i class="fas fa-user-tie"></i></span>
                    <span class="link-text">Master Jabatan</span>
                </a>
                @endcan

                {{-- ===== LAINNYA ===== --}}
                @can('activity_logs.view')
                    <div class="sidebar-section-label">Lainnya</div>

                    <a href="{{ route('admin.activity-logs.index') }}"
                       class="sidebar-link @if(request()->routeIs('admin.activity-logs.*')) active @endif"
                        <span class="link-icon"><i class="fas fa-clipboard-list"></i></span>
                        <span class="link-text">Log Aktivitas</span>
                    </a>
                @endcan

                {{-- ===== ROLE & HAK AKSES ===== --}}
                @can('roles.view')
                    <div class="sidebar-section-label">Role & Hak Akses</div>

                    <a href="{{ route('admin.roles.index') }}"
                       class="sidebar-link @if(request()->routeIs('admin.roles.*')) active @endif"
                        <span class="link-icon"><i class="fas fa-user-tag"></i></span>
                        <span class="link-text">Role</span>
                    </a>
                @endcan

                <form id="permissionRoleForm" action="" method="GET" style="display:none;">
                    @csrf
                    <input type="hidden" id="permissionRoleId" name="role">
                </form>
            </nav>

            <div class="sidebar-footer">
                <button type="button" class="btn btn-sidebar-logout" onclick="document.getElementById('logoutConfirmModal').classList.add('show')">
                    <i class="fas fa-right-from-bracket"></i> Logout
                </button>
            </div>
        </aside>

        {{-- ============================================
             MAIN CONTENT
             ============================================ --}}
        <div class="admin-main">

            {{-- TOPBAR --}}
            <header class="admin-topbar">
                <div class="topbar-left">
                    <button class="sidebar-toggle" onclick="toggleSidebar()" aria-label="Toggle sidebar">
                        <i class="fas fa-bars"></i>
                    </button>
                    <div class="topbar-breadcrumb">
                        Admin / <strong>@yield('page-title', 'Dashboard')</strong>
                    </div>
                </div>

                <div class="topbar-right">
                    {{-- SEARCH — buka overlay pencarian konten --}}
                    <button class="topbar-icon-btn" id="topbarSearchBtn" title="Cari konten" aria-label="Cari" aria-haspopup="dialog">
                        <i class="fas fa-search"></i>
                    </button>

                    <button class="topbar-icon-btn" id="themeToggle" type="button"
                            data-theme-toggle aria-pressed="false"
                            title="Mode terang aktif — klik untuk mode gelap" aria-label="Aktifkan mode gelap">
                        <i class="fas fa-moon" data-theme-icon></i>
                    </button>

                    {{-- NOTIFIKASI — kunjungan tamu baru, draft konten, aktivitas penting --}}
                    @php
                        $notifUnread     = (int) ($topbarNotifs['unread_count'] ?? 0);
                        $notifNewTamu    = (int) ($topbarNotifs['new_tamu_count'] ?? 0);
                        $notifDraftCount = (int) ($topbarNotifs['draft_count'] ?? 0);
                        $notifItems      = $topbarNotifs['items'] ?? [];
                        // Detail item dirender langsung di Dashboard; halaman admin
                        // lain memuatnya lewat polling saat halaman/tombol lonceng
                        // dibuka agar markup halaman lain tetap ringan & fokus.
                        $notifShowDetails = request()->routeIs('admin.dashboard');
                    @endphp
                    <div class="topbar-dropdown-wrap">
                        <button class="topbar-icon-btn {{ $notifUnread > 0 ? 'has-unread' : '' }}" id="notifBtn" title="Notifikasi"
                                aria-label="Notifikasi{{ $notifUnread > 0 ? ' — ' . $notifUnread . ' belum dibaca' : '' }}"
                                aria-haspopup="true" aria-expanded="false" data-dropdown-toggle="notifDropdown">
                            <i class="fas fa-bell"></i>
                            <span class="notif-badge-btn" id="notifBadge" {{ $notifUnread === 0 ? 'hidden' : '' }}>{{ $notifUnread > 99 ? '99+' : $notifUnread }}</span>
                        </button>
                        <div class="topbar-dropdown topbar-notif-dropdown" id="notifDropdown" role="menu" aria-label="Daftar notifikasi">
                            <div class="topbar-dropdown-head topbar-notif-head">
                                <span><i class="fas fa-bell" aria-hidden="true"></i> Notifikasi</span>
                                <button type="button" class="topbar-notif-markall" id="notifReadAll" {{ $notifUnread === 0 ? 'hidden' : '' }}>
                                    Tandai semua dibaca
                                </button>
                            </div>
                            <div id="notifList" class="topbar-notif-list">
                                @if ($notifNewTamu > 0 || $notifDraftCount > 0)
                                    <div class="topbar-notif-summary">
                                        @if ($notifNewTamu > 0)
                                            <span><i class="fas fa-id-card" aria-hidden="true"></i> {{ $notifNewTamu }} tamu baru mendaftar</span>
                                        @endif
                                        @if ($notifDraftCount > 0)
                                            <span><i class="fas fa-clock" aria-hidden="true"></i> {{ $notifDraftCount }} konten masih draft</span>
                                        @endif
                                    </div>
                                @endif
                                @if ($notifShowDetails)
                                    @forelse ($notifItems as $notif)
                                        <a href="{{ $notif['url'] }}"
                                           class="topbar-dropdown-item topbar-notif-item {{ $notif['unread'] ? 'is-unread' : '' }}"
                                           data-notif-key="{{ $notif['key'] ?? '' }}"
                                           data-notif-url="{{ $notif['url'] }}">
                                            <span class="topbar-dropdown-icon {{ $notif['tone'] }}"><i class="{{ $notif['icon'] }}" aria-hidden="true"></i></span>
                                            <span class="topbar-dropdown-body">
                                                <span class="topbar-dropdown-text">{{ $notif['text'] }}</span>
                                                @if (! empty($notif['detail']))
                                                    <span class="topbar-dropdown-detail">{{ $notif['detail'] }}</span>
                                                @endif
                                                <span class="topbar-dropdown-time"><i class="far fa-clock" aria-hidden="true"></i> {{ $notif['time'] }}</span>
                                            </span>
                                        </a>
                                    @empty
                                        <div class="topbar-dropdown-empty">
                                            <i class="fas fa-check-circle"></i>
                                            <div>Tidak ada notifikasi</div>
                                        </div>
                                    @endforelse
                                @elseif (! empty($notifItems))
                                    <div class="topbar-dropdown-empty topbar-notif-loading">
                                        <i class="fas fa-spinner fa-spin"></i>
                                        <div>Memuat notifikasi...</div>
                                    </div>
                                @else
                                    <div class="topbar-dropdown-empty">
                                        <i class="fas fa-check-circle"></i>
                                        <div>Tidak ada notifikasi</div>
                                    </div>
                                @endif
                            </div>
                            <a href="{{ route('admin.activity-logs.index') }}" class="topbar-dropdown-footer topbar-notif-footer">
                                <i class="fas fa-list-check" aria-hidden="true"></i>
                                Lihat semua aktivitas
                            </a>
                        </div>
                    </div>

                    <div class="topbar-divider"></div>

                    {{-- USER MENU — data user asli + dropdown profil/logout --}}
                    <div class="topbar-dropdown-wrap">
                        <div class="topbar-user" id="userMenuBtn" role="button" tabindex="0"
                             aria-haspopup="true" aria-expanded="false" data-dropdown-toggle="userDropdown">
                            <div class="topbar-avatar">{{ $topbarUser['initials'] }}</div>
                            <div class="topbar-user-info">
                                <div class="topbar-user-name">{{ $topbarUser['name'] }}</div>
                                <div class="topbar-user-role">{{ $topbarUser['role'] }}</div>
                            </div>
                            <i class="fas fa-chevron-down" style="font-size:0.6rem; color:#9ca3af; margin-left:0.25rem;"></i>
                        </div>
                        <div class="topbar-dropdown dropdown-right" id="userDropdown" role="menu" aria-label="Menu akun">
                            <div class="topbar-dropdown-head">
                                <div class="topbar-avatar" style="width:30px;height:30px;font-size:0.72rem;">{{ $topbarUser['initials'] }}</div>
                                <div style="min-width:0;">
                                    <div class="topbar-dropdown-user-name">{{ $topbarUser['name'] }}</div>
                                    <div class="topbar-dropdown-user-mail">{{ $topbarUser['email'] }}</div>
                                </div>
                            </div>
                            <a href="{{ $topbarUser['profile_url'] }}" class="topbar-dropdown-item">
                                <span class="topbar-dropdown-icon blue"><i class="fas fa-user"></i></span>
                                <span class="topbar-dropdown-body">
                                    <span class="topbar-dropdown-text">Profil Saya</span>
                                </span>
                            </a>
                            <a href="{{ route('admin.settings') }}" class="topbar-dropdown-item">
                                <span class="topbar-dropdown-icon amber"><i class="fas fa-gear"></i></span>
                                <span class="topbar-dropdown-body">
                                    <span class="topbar-dropdown-text">Pengaturan</span>
                                </span>
                            </a>
                            <button type="button" class="topbar-dropdown-item as-button" onclick="showLogoutModal()">
                                <span class="topbar-dropdown-icon red"><i class="fas fa-right-from-bracket"></i></span>
                                <span class="topbar-dropdown-body">
                                    <span class="topbar-dropdown-text">Logout</span>
                                </span>
                            </button>
                        </div>
                    </div>
                </div>
            </header>

            {{-- SEARCH OVERLAY --}}
            <div class="topbar-search-overlay" id="topbarSearchOverlay" role="dialog" aria-modal="true" aria-label="Pencarian">
                <div class="topbar-search-dialog">
                    <div class="topbar-search-box">
                        <i class="fas fa-search"></i>
                        <input type="text" id="topbarSearchInput" placeholder="Cari apa saja di admin..."
                               autocomplete="off">
                        <button type="button" class="topbar-search-esc" onclick="closeTopbarSearch()">ESC</button>
                    </div>
                    <div class="topbar-search-hint" id="topbarSearchHint">
                        Ketik minimal 2 karakter untuk mencari data di modul yang dapat Anda akses.
                        <span class="d-block mt-1" style="font-size:0.72rem; opacity:0.75;">
                            Tips: cari berdasarkan waktu — mis. &ldquo;hari ini&rdquo;, &ldquo;kemarin&rdquo;, &ldquo;17 sep&rdquo;, &ldquo;sep 2026&rdquo;, &ldquo;3 jam terakhir&rdquo;, atau &ldquo;01:53&rdquo;.
                        </span>
                    </div>
                    <div class="topbar-search-results" id="topbarSearchResults" hidden></div>
                </div>
            </div>

            {{-- PAGE CONTENT (container transisi) --}}
            <main class="admin-content" data-pt-animate>
                @yield('content')
            </main>

        </div>

        {{-- Bootstrap JS --}}
        <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js"></script>

        {{-- SweetAlert2: pop-up notifikasi (sukses/gagal) --}}
        <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

        {{-- Helper notifikasi SweetAlert bersama (admin, portal karyawan, publik) --}}
        <script src="{{ asset('js/swal-helper.js') }}"></script>

        {{-- Datepicker global: inisialisasi otomatis seluruh input
             <x-date-picker /> maupun input class=".datepicker". --}}
        <script src="{{ asset('js/date-picker.js') }}?v={{ @filemtime(public_path('js/date-picker.js')) }}" defer></script>

        {{-- Client-side router: pindah halaman tanpa reload layout,
             cache memori per halaman, micro-transition 60ms --}}
        {{-- Engine tema bersama: sinkron localStorage ↔ cookie, ikon tombol,
             preferensi sistem, dan event `admin:theme-changed` (Pengaturan). --}}
        <script src="{{ asset('js/theme.js') }}?v={{ @filemtime(public_path('js/theme.js')) }}" defer></script>

        <script src="{{ asset('js/router.js') }}" defer></script>

        <script>
            function toggleSidebar() {
                const sidebar = document.getElementById('adminSidebar');
                const overlay = document.getElementById('sidebarOverlay');
                sidebar.classList.toggle('show');
                overlay.classList.toggle('show');
            }

            function showLogoutModal() {
                document.getElementById('logoutConfirmModal').classList.add('show');
            }
            function hideLogoutModal() {
                document.getElementById('logoutConfirmModal').classList.remove('show');
            }
        </script>

        {{-- ============================================================
             SIDEBAR ACTIVE HANDLER — 1x KLIK LANGSUNG AKTIF
             ------------------------------------------------------------
             Dipasang SEBELUM </body>. Tiga tanggung jawab:
             1. Klik 1x  → cabut .active dari menu lama, tempel ke menu
                yang diklik (instan, sebelum router selesai swap konten).
             2. Refresh  → tandai menu yang href-nya cocok dengan
                window.location.href saat halaman dimuat.
             3. Hanya 1 menu yang aktif dalam satu waktu; menu dummy
                (href="#") tidak pernah ikut menyala.
             ============================================================ --}}
        <script>
            (function () {
                'use strict';

                var PLN_YELLOW = '#FFE600';
                var nav = document.getElementById('sidebarNav');
                if (!nav) return;

                /* ---- Normalisasi path: buang trailing "/" kecuali root ---- */
                function normalizePath(url) {
                    try {
                        var u = new URL(url, window.location.origin);
                        var p = u.pathname;
                        if (p.length > 1 && p.charAt(p.length - 1) === '/') {
                            p = p.slice(0, -1);
                        }
                        return { path: p, search: u.search };
                    } catch (e) {
                        return { path: null, search: '' };
                    }
                }

                /* ---- Cabut .active dari SEMUA menu lalu tempel ke 1 link ---- */
                function setActiveLink(targetLink) {
                    var links = nav.querySelectorAll('a.sidebar-link');
                    for (var i = 0; i < links.length; i++) {
                        links[i].classList.remove('active');
                    }
                    if (targetLink) {
                        targetLink.classList.add('active');
                    }
                }

                /* ---- (2) REFRESH / LOAD PERTAMA: cocokkan dengan URL Laravel ---- */
                function syncWithCurrentUrl() {
                    var current = normalizePath(window.location.href);
                    if (!current.path) return;

                    var links = nav.querySelectorAll('a.sidebar-link[href]');
                    var best = null;
                    var bestLen = -1;

                    for (var i = 0; i < links.length; i++) {
                        var a = links[i];
                        var hrefAttr = a.getAttribute('href');
                        if (!hrefAttr || hrefAttr === '#') {   // menu dummy → selalu non-aktif
                            a.classList.remove('active');
                            continue;
                        }

                        var link = normalizePath(a.href);
                        if (!link.path) continue;

                        var isExact  = link.path === current.path && link.search === current.search;
                        var isParent = link.search === '' &&
                                       current.path !== link.path &&
                                       current.path.indexOf(link.path + '/') === 0;

                        if (isExact || isParent) {
                            if (link.path.length > bestLen) {  // prefix paling spesifik menang
                                best = a;
                                bestLen = link.path.length;
                            }
                        } else {
                            a.classList.remove('active');
                        }
                    }

                    setActiveLink(best);
                }

                /* ---- (1) KLIK 1x: pindahkan .active secara instan ---- */
                nav.addEventListener('click', function (event) {
                    var link = event.target.closest ? event.target.closest('a.sidebar-link') : null;
                    if (!link || !nav.contains(link)) return;

                    var hrefAttr = link.getAttribute('href');

                    // Menu dummy (#) → jangan menyala, biarkan default browser
                    if (!hrefAttr || hrefAttr === '#') {
                        event.preventDefault();
                        return;
                    }

                    // Jangan reorder saat klik modifier (buka tab baru dsb.)
                    if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;

                    // Pindahkan highlight SEKARANG (1x klik, tanpa menunggu router)
                    setActiveLink(link);
                    // Router (router.js) melanjutkan navigasi konten secara normal.
                });

                /* ---- Jalankan saat load pertama & setelah refresh ---- */
                if (document.readyState === 'loading') {
                    document.addEventListener('DOMContentLoaded', syncWithCurrentUrl);
                } else {
                    syncWithCurrentUrl();
                }

                /* ---- Jaga konsistensi saat router selesai pindah halaman ---- */
                document.addEventListener('pt:after-swap', syncWithCurrentUrl);
            })();
        </script>

        {{-- ============================================
             LOGOUT CONFIRMATION MODAL
             ============================================ --}}
        <div id="logoutConfirmModal" class="modal-pln-overlay" onclick="if(event.target===this) hideLogoutModal()">
            <div class="modal-pln-dialog">
                <div class="modal-pln-icon">
                    <i class="fas fa-right-from-bracket"></i>
                </div>
                <h6 class="modal-pln-title">Konfirmasi Logout</h6>
                <p class="modal-pln-text">Apakah Anda yakin mau keluar dari halaman admin?</p>
                <div class="modal-pln-actions">
                    <button type="button" class="btn-corp btn-corp-cancel" onclick="hideLogoutModal()">
                        <i class="fas fa-xmark"></i> Batal
                    </button>
                    <form method="POST" action="{{ route('logout') }}" style="display:inline;">
                        @csrf
                        <button type="submit" class="btn-corp btn-corp-logout">
                            <i class="fas fa-right-from-bracket"></i> Keluar
                        </button>
                    </form>
                </div>
            </div>
        </div>

        {{-- ============================================================
             LONCENG NOTIFIKASI — seluruh halaman admin
             ----------------------------------------------------------
             - Poll tiap 60 detik selama tab aktif; badge = jumlah
               notifikasi belum dibaca (tamu baru, draft, aktivitas).
             - Membuka dropdown menyegarkan daftar dari server tanpa
               menandai semuanya dibaca.
             - Klik satu item → otomatis mark as read item itu saja lalu
               membuka tautannya. Tombol "Tandai semua dibaca" menandai
               seluruh notifikasi akun ini.
             - Tutup otomatis saat klik di luar / Escape, dan saling
               eksklusif dengan dropdown profil (ditangani blok TOPBAR
               INTERACTIONS di bawah).
             ============================================================ --}}
        <script>
            (function () {
                'use strict';

                var POLL_URL     = '{{ route('admin.notifications.poll') }}';
                var READ_URL     = '{{ route('admin.notifications.read') }}';
                var READ_ALL_URL = '{{ route('admin.notifications.read-all') }}';
                var INTERVAL     = 60000;
                var timer        = null;
                var busy         = false;

                function badgeEl()   { return document.getElementById('notifBadge'); }
                function listEl()    { return document.getElementById('notifList'); }
                function btnEl()     { return document.getElementById('notifBtn'); }
                function readAllEl() { return document.getElementById('notifReadAll'); }

                function escapeHtml(str) {
                    return String(str).replace(/[&<>"']/g, function (c) {
                        return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
                    });
                }

                function applyUnread(count) {
                    count = Math.max(0, parseInt(count, 10) || 0);
                    var badge = badgeEl();
                    if (badge) {
                        badge.hidden = count === 0;
                        badge.textContent = count > 99 ? '99+' : String(count);
                    }
                    var btn = btnEl();
                    if (btn) btn.classList.toggle('has-unread', count > 0);
                    var readAll = readAllEl();
                    if (readAll) readAll.hidden = count === 0;
                }

                function renderItems(data) {
                    var list = listEl();
                    if (!list) return;

                    var items = (data.items || []).slice(0, 4);
                    var newTamu = parseInt(data.new_tamu_count, 10) || 0;
                    var draft = parseInt(data.draft_count, 10) || 0;
                    var html = '';

                    if (newTamu > 0 || draft > 0) {
                        html += '<div class="topbar-notif-summary">';
                        if (newTamu > 0) {
                            html += '<span><i class="fas fa-id-card" aria-hidden="true"></i> ' + newTamu + ' tamu baru mendaftar</span>';
                        }
                        if (draft > 0) {
                            html += '<span><i class="fas fa-clock" aria-hidden="true"></i> ' + draft + ' konten masih draft</span>';
                        }
                        html += '</div>';
                    }

                    if (!items.length) {
                        if (html === '') {
                            list.innerHTML = '<div class="topbar-dropdown-empty">' +
                                '<i class="fas fa-check-circle"></i><div>Tidak ada notifikasi</div></div>';
                        } else {
                            list.innerHTML = html;
                        }
                        return;
                    }

                    html += items.map(function (n) {
                        return '<a href="' + escapeHtml(n.url) + '" class="topbar-dropdown-item topbar-notif-item ' +
                                (n.unread ? 'is-unread' : '') + '" data-notif-key="' + escapeHtml(n.key || '') + '" data-notif-url="' + escapeHtml(n.url) + '">' +
                            '<span class="topbar-dropdown-icon ' + escapeHtml(n.tone) + '"><i class="' + escapeHtml(n.icon) + '" aria-hidden="true"></i></span>' +
                            '<span class="topbar-dropdown-body">' +
                                '<span class="topbar-dropdown-text">' + escapeHtml(n.text) + '</span>' +
                                (n.detail ? '<span class="topbar-dropdown-detail">' + escapeHtml(n.detail) + '</span>' : '') +
                                '<span class="topbar-dropdown-time"><i class="far fa-clock" aria-hidden="true"></i> ' + escapeHtml(n.time) + '</span>' +
                            '</span>' +
                        '</a>';
                    }).join('');

                    list.innerHTML = html;
                }

                function csrfToken() {
                    var meta = document.querySelector('meta[name="csrf-token"]');
                    if (meta && meta.content) return meta.content;
                    var input = document.querySelector('input[name="_token"]');
                    return input ? input.value : '';
                }

                function postAction(url, payload, keepalive) {
                    var token = csrfToken();
                    var body = Object.assign({ _token: token }, payload || {});

                    return fetch(url, {
                        method: 'POST',
                        credentials: 'same-origin',
                        cache: 'no-store',
                        keepalive: !!keepalive,
                        headers: {
                            'Content-Type': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': token
                        },
                        body: JSON.stringify(body)
                    }).then(function (res) {
                        return res.text().then(function (text) {
                            var data = {};
                            try { data = text ? JSON.parse(text) : {}; } catch (e) { /* bukan JSON */ }
                            if (!res.ok) {
                                var err = new Error((data && data.message) || ('HTTP ' + res.status));
                                err.status = res.status;
                                throw err;
                            }
                            return data;
                        });
                    });
                }

                function showActionError(message, err) {
                    console.error('[Notifikasi] ' + message, err || '');
                    if (window.AdminSwal && typeof window.AdminSwal.error === 'function') {
                        window.AdminSwal.error(message + (err && err.message ? ' (' + err.message + ')' : ''));
                    }
                }

                function poll() {
                    if (busy) return Promise.resolve(null);

                    return fetch(POLL_URL, {
                        credentials: 'same-origin',
                        cache: 'no-store',
                        headers: {
                            'X-Requested-With': 'XMLHttpRequest',
                            'Accept': 'application/json'
                        }
                    })
                        .then(function (res) {
                            if (!res.ok) throw new Error('HTTP ' + res.status);
                            return res.json();
                        })
                        .then(function (data) {
                            if (!data) return null;
                            applyUnread(data.unread_count || 0);
                            renderItems(data);
                            return data;
                        })
                        .catch(function (err) {
                            console.error('[Notifikasi] Gagal memuat notifikasi terbaru', err || '');
                            return null;
                        });
                }

                function markItemRead(item) {
                    if (!item) return;
                    var key = item.getAttribute('data-notif-key') || '';
                    var wasUnread = item.classList.contains('is-unread');

                    item.classList.remove('is-unread');

                    if (wasUnread) {
                        var badge = badgeEl();
                        var current = badge ? (parseInt(badge.textContent, 10) || 0) : 0;
                        applyUnread(Math.max(0, current - 1));
                    }

                    if (!key) return;

                    postAction(READ_URL, { key: key }, true)
                        .then(function (data) {
                            if (data && typeof data.unread_count === 'number') {
                                applyUnread(data.unread_count);
                            }
                        })
                        .catch(function (err) {
                            if (wasUnread) item.classList.add('is-unread');
                            showActionError('Gagal menandai notifikasi dibaca.', err);
                            poll();
                        });
                }

                function markAllRead() {
                    if (busy) return;
                    busy = true;

                    var readAllBtn = readAllEl();
                    if (readAllBtn) readAllBtn.disabled = true;

                    // Optimistis sementara; bila request gagal akan dikembalikan
                    // ke state terbaru dari database lewat poll().
                    applyUnread(0);
                    var list = listEl();
                    if (list) {
                        list.querySelectorAll('.topbar-notif-item.is-unread').forEach(function (el) {
                            el.classList.remove('is-unread');
                        });
                    }

                    postAction(READ_ALL_URL, {})
                        .then(function (data) {
                            busy = false;
                            if (readAllBtn) readAllBtn.disabled = false;

                            if (data && typeof data.unread_count === 'number') {
                                applyUnread(data.unread_count);
                            }
                            if (data && Array.isArray(data.items)) {
                                renderItems(data);
                            } else {
                                return poll();
                            }
                        })
                        .catch(function (err) {
                            busy = false;
                            if (readAllBtn) readAllBtn.disabled = false;

                            showActionError('Gagal menandai semua notifikasi dibaca.', err);
                            // Sinkronkan ulang UI dengan status tersimpan di DB.
                            poll();
                        });
                }

                document.addEventListener('click', function (e) {
                    if (!e.target.closest) return;

                    var trigger = e.target.closest('#notifBtn');
                    if (trigger) {
                        var dd = document.getElementById('notifDropdown');
                        var willOpen = dd && !dd.classList.contains('open');
                        if (willOpen) setTimeout(poll, 0);
                        return;
                    }

                    var readAll = e.target.closest('#notifReadAll');
                    if (readAll) {
                        e.preventDefault();
                        markAllRead();
                        return;
                    }

                    var item = e.target.closest('.topbar-notif-item');
                    if (item) {
                        markItemRead(item);
                    }
                });

                function stopPolling() {
                    if (timer) {
                        clearInterval(timer);
                        timer = null;
                    }
                }

                function startPolling() {
                    stopPolling();
                    if (document.hidden) return;
                    poll();
                    timer = setInterval(poll, INTERVAL);
                }

                startPolling();

                // Navigasi SPA hanya menukar konten; header tetap ada.
                document.addEventListener('pt:after-swap', poll);

                document.addEventListener('visibilitychange', function () {
                    if (document.hidden) {
                        stopPolling();
                    } else {
                        startPolling();
                    }
                });

                window.addEventListener('online', poll);
                window.addEventListener('pagehide', stopPolling);
            })();
        </script>

        {{-- ============================================================
             TOPBAR INTERACTIONS — dropdown notifikasi & user,
             overlay pencarian, keyboard shortcuts
             ============================================================ --}}
        <script>
            (function () {
                'use strict';

                /* =========================
                   DROPDOWN GENERIK
                   ========================= */
                var openDropdown = null;

                function closeAllDropdowns() {
                    document.querySelectorAll('.topbar-dropdown.open').forEach(function (dd) {
                        dd.classList.remove('open');
                        var trigger = document.querySelector('[data-dropdown-toggle="' + dd.id + '"]');
                        if (trigger) trigger.setAttribute('aria-expanded', 'false');
                    });
                    openDropdown = null;
                }

                function toggleDropdown(id, trigger) {
                    var dd = document.getElementById(id);
                    if (!dd) return;
                    var willOpen = !dd.classList.contains('open');
                    closeAllDropdowns();
                    if (willOpen) {
                        dd.classList.add('open');
                        if (trigger) trigger.setAttribute('aria-expanded', 'true');
                        openDropdown = dd;
                    }
                }

                document.addEventListener('click', function (e) {
                    var trigger = e.target.closest ? e.target.closest('[data-dropdown-toggle]') : null;
                    if (trigger) {
                        e.preventDefault();
                        toggleDropdown(trigger.getAttribute('data-dropdown-toggle'), trigger);
                        return;
                    }
                    if (openDropdown && !e.target.closest('.topbar-dropdown')) {
                        closeAllDropdowns();
                    }
                });

                document.addEventListener('keydown', function (e) {
                    if (e.key === 'Escape') closeAllDropdowns();
                });

                /* =========================
                   SEARCH OVERLAY
                   ========================= */
                var overlay = document.getElementById('topbarSearchOverlay');
                var searchBtn = document.getElementById('topbarSearchBtn');
                var searchInput = document.getElementById('topbarSearchInput');
                var resultsBox = document.getElementById('topbarSearchResults');
                var hintText = document.getElementById('topbarSearchHint');
                var searchTimer = null;

                function openSearch() {
                    if (!overlay) return;
                    overlay.classList.add('open');
                    closeAllDropdowns();
                    setTimeout(function () { if (searchInput) searchInput.focus(); }, 60);
                }

                window.closeTopbarSearch = function () {
                    if (!overlay) return;
                    overlay.classList.remove('open');
                    if (searchInput) searchInput.value = '';
                    if (resultsBox) { resultsBox.hidden = true; resultsBox.innerHTML = ''; }
                    if (hintText) hintText.style.display = '';
                };

                if (searchBtn) searchBtn.addEventListener('click', openSearch);

                if (overlay) {
                    overlay.addEventListener('click', function (e) {
                        if (e.target === overlay) window.closeTopbarSearch();
                    });
                }

                document.addEventListener('keydown', function (e) {
                    if (e.key === 'Escape') window.closeTopbarSearch();
                    // Ctrl/Cmd + K membuka pencarian
                    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
                        e.preventDefault();
                        openSearch();
                    }
                });

                function escapeHtml(str) {
                    return String(str).replace(/[&<>"']/g, function (c) {
                        return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
                    });
                }

                function renderResults(groups) {
                    if (!resultsBox) return;
                    var html = '';

                    groups.forEach(function (group) {
                        if (!group.items.length) return;
                        html += '<div class="topbar-search-group-label">' + escapeHtml(group.label) + '</div>';
                        group.items.forEach(function (item) {
                            var icon = escapeHtml(group.icon || 'fa-file-lines');
                            html += '<a class="topbar-search-item" href="' + escapeHtml(item.url) + '">' +
                                '<i class="fas ' + icon + '"></i>' +
                                '<span>' + escapeHtml(item.title) + '</span>' +
                                '<span class="meta">' + escapeHtml(item.meta) + '</span>' +
                                '</a>';
                        });
                    });

                    if (html === '') {
                        resultsBox.innerHTML = '<div class="topbar-search-empty">Tidak ada hasil untuk "' +
                            escapeHtml(searchInput.value) + '"</div>';
                    } else {
                        resultsBox.innerHTML = html;
                    }

                    hintText.style.display = 'none';
                    resultsBox.hidden = false;
                }

                function runSearch(q) {
                    fetch('{{ route("admin.search") }}?q=' + encodeURIComponent(q), {
                        headers: { 'X-Requested-With': 'XMLHttpRequest' }
                    })
                        .then(function (res) { return res.ok ? res.json() : []; })
                        .then(renderResults)
                        .catch(function () {
                            if (resultsBox) {
                                resultsBox.innerHTML = '<div class="topbar-search-empty">Pencarian gagal. Coba lagi.</div>';
                                hintText.style.display = 'none';
                                resultsBox.hidden = false;
                            }
                        });
                }

                if (searchInput) {
                    searchInput.addEventListener('input', function () {
                        var q = this.value.trim();
                        clearTimeout(searchTimer);
                        if (q.length < 2) {
                            if (resultsBox) resultsBox.hidden = true;
                            if (hintText) hintText.style.display = '';
                            return;
                        }
                        searchTimer = setTimeout(function () { runSearch(q); }, 250);
                    });
                }
            })();
        </script>

        @stack('scripts')
    </body>
</html>
@endif
