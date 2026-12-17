<!-- ============================================================
     RESPONS PARTIAL untuk CLIENT-SIDE ROUTER (public/js/router.js)
     ------------------------------------------------------------
     Router mengirim header `X-Partial: 1` + XMLHttpRequest saat
     prefetch hover / klik navigasi. Bila header itu ada, server hanya
     membalas dokumen MINIMAL (judul + style halaman + isi konten) —
     topbar portal, footer & script CDN tidak di-render ulang sehingga
     perpindahan halaman portal instan tanpa reload penuh.
     Komposer KaryawanLayoutComposer juga di-skip (header sama).
     Script halaman (@@push('scripts')) ikut di dalam <main> agar
     router.js mengeksekusi ulang setelah swap.
     ============================================================ -->
@if(request()->header('X-Partial') === '1' && request()->header('X-Requested-With') === 'XMLHttpRequest')
<!DOCTYPE html>
<html lang="id" class="{{ \App\Support\Theme::htmlClass(request()) }}" data-theme-pref="{{ \App\Support\Theme::preference(request()) }}" data-user-id="{{ auth()->id() }}">
<head>
    <meta charset="utf-8">
    <title>@yield('title', 'Portal Karyawan — PLN Nusantara Power')</title>
    @stack('vendor_styles')
    @stack('styles')
</head>
<body class="kry-body" data-partial-content=".kry-main">
    <main class="kry-main" data-pt-animate>
        <div class="kry-container">
            @if (session('success'))
                <div class="kry-alert kry-alert-success" role="status">
                    <i class="fas fa-circle-check"></i> {{ session('success') }}
                </div>
            @endif
            @if (session('warning'))
                <div class="kry-alert kry-alert-warning" role="status">
                    <i class="fas fa-circle-info"></i> {{ session('warning') }}
                </div>
            @endif
            @yield('content')
            @stack('vendor_scripts')
            @stack('scripts')
        </div>
    </main>
</body>
</html>
@else
<!DOCTYPE html>
<html lang="id" class="{{ \App\Support\Theme::htmlClass(request()) }}" data-theme-pref="{{ \App\Support\Theme::preference(request()) }}" data-user-id="{{ auth()->id() }}">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <meta name="description" content="Portal Karyawan — PLN Nusantara Power" />
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Portal Karyawan — PLN Nusantara Power')</title>

    @include('layouts.partials.theme-head')

    <link rel="icon" type="image/png" href="{{ asset('assets/images/logo-pln1.png') }}" />

    {{-- Font Awesome 6 — pola sama dengan layout publik/admin --}}
    <link rel="preconnect" href="https://cdnjs.cloudflare.com" crossorigin>
    <link rel="stylesheet" media="print" onload="this.media='all'"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.3.0/css/all.min.css" crossorigin="anonymous" referrerpolicy="no-referrer">
    <noscript>
        <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.3.0/css/all.min.css">
    </noscript>

    {{-- Typography: Plus Jakarta Sans (brand PLN NP), fallback Inter --}}
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet" />

    {{-- Aset vendor khusus modul portal (Bootstrap + admin.css) — hanya
         di-push oleh view modul yang membutuhkannya (Akses Admin). --}}
    @stack('vendor_styles')

    {{-- Token & tema terpusat (light/dark) — dimuat sebelum css portal. --}}
    <link rel="stylesheet" href="{{ asset('css/theme.css') }}?v={{ @filemtime(public_path('css/theme.css')) }}" />

    <link rel="stylesheet" href="{{ asset('css/karyawan.css') }}" />

    {{-- Datepicker global (<x-date-picker />) — tampilan seragam dengan
         Form Registrasi Tamu. Dimuat setelah karyawan.css. --}}
    <link rel="stylesheet" href="{{ asset('css/date-picker.css') }}?v={{ @filemtime(public_path('css/date-picker.css')) }}" />
    @push('styles')
    <style>
        /* ============================================
           TOPBAR / NAVBAR - Konsisten & Rapi
           ============================================ */
        .kry-topbar {
            position: sticky;
            top: 0;
            z-index: 100;
            background: var(--kry-topbar-bg, #0056a3);
            color: #fff;
            box-shadow: 0 2px 8px rgba(0,0,0,0.12);
        }

        .kry-topbar-inner {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: nowrap;
            min-width: 0;
            padding: 0.5rem 1.5rem;
            min-height: 64px;
            gap: 1.5rem;
        }

        /* ---- LOGO (KIRI) ---- */
        .kry-brand {
            display: flex;
            align-items: center;
            gap: 0.6rem;
            text-decoration: none;
            color: #fff;
            flex-shrink: 0;
        }

        .kry-brand img {
            height: 34px;
            width: auto;
            object-fit: contain;
        }

        .kry-brand-text {
            display: flex;
            flex-direction: column;
            line-height: 1.2;
        }

        .kry-brand-text strong {
            font-size: 1.05rem;
            font-weight: 700;
            color: #fff;
            letter-spacing: -0.01em;
        }

        .kry-brand-text small {
            font-size: 0.7rem;
            font-weight: 500;
            color: rgba(255,255,255,0.75);
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        /* ---- NAV MENU (TENGAH) ---- */
        .kry-nav {
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 0.15rem 0.25rem;
            flex: 1 1 auto;
            min-width: 0;
            justify-content: center;
        }

        .kry-nav-link {
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            padding: 0.45rem 0.55rem;
            font-size: 0.85rem;
            font-weight: 500;
            color: rgba(255,255,255,0.85);
            text-decoration: none;
            border-radius: 8px;
            transition: all 0.2s ease;
            white-space: nowrap;
            position: relative;
        }

        .kry-nav-link i {
            font-size: 1rem;
            color: rgba(255,255,255,0.85);
            transition: color 0.2s ease;
        }

        .kry-nav-link:hover {
            color: #fff;
            background: rgba(255,255,255,0.12);
        }

        .kry-nav-link:hover i {
            color: #fff;
        }

        /* Active state: underline subtle, bukan pill */
        .kry-nav-link.active {
            color: #fff;
        }

        .kry-nav-link.active i {
            color: #fff;
        }

        .kry-nav-link.active::after {
            content: '';
            position: absolute;
            bottom: 2px;
            left: 50%;
            transform: translateX(-50%);
            width: 20px;
            height: 2px;
            background: #FFE600;
            border-radius: 2px;
        }

        /* ---- DROPDOWN AKSES ADMIN ---- */
        .kry-dropdown-wrap {
            position: relative;
        }

        .kry-dropdown {
            position: absolute;
            top: 100%;
            left: 0;
            min-width: 210px;
            padding: 0.5rem 0;
            background: var(--dropdown-bg, #fff);
            border: 1px solid var(--line, rgba(0,0,0,0.08));
            border-radius: 12px;
            box-shadow: 0 10px 40px rgba(0,0,0,0.18);
            z-index: 1000;
            display: none;
            animation: kryDropdownFade 0.2s ease;
            margin-top: 0.35rem;
        }

        .kry-dropdown.open {
            display: block;
        }

        /* Menu admin bisa banyak (sesuai permission) — batasi tinggi
           agar daftar dapat digulir dan tidak terpotong viewport. */
        .kry-dropdown-admin {
            min-width: 240px;
            max-height: min(70vh, 560px);
            overflow-y: auto;
        }

        @keyframes kryDropdownFade {
            from { opacity: 0; transform: translateY(-6px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .kry-dropdown-header {
            padding: 0.65rem 1rem;
            background: var(--kry-primary, #0056a3);
            color: #fff;
            border-radius: 12px 12px 0 0;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            font-size: 0.8rem;
            font-weight: 600;
            letter-spacing: 0.3px;
        }

        .kry-dropdown-divider {
            height: 1px;
            background: rgba(0,0,0,0.06);
            margin: 0.2rem 0.5rem;
        }

        .kry-dropdown-item {
            display: flex;
            align-items: center;
            gap: 0.65rem;
            padding: 0.55rem 1rem;
            color: var(--ink-heading, #1f2937);
            font-size: 0.875rem;
            font-weight: 500;
            text-decoration: none;
            transition: all 0.15s ease;
        }

        .kry-dropdown-item i {
            width: 1.25rem;
            font-size: 0.95rem;
            color: var(--ink-muted, #6b7280);
            transition: color 0.15s ease;
        }

        .kry-dropdown-item:hover {
            background: var(--panel-hover, #f0f7ff);
            color: var(--kry-primary, #0056a3);
        }

        .kry-dropdown-item:hover i {
            color: var(--kry-primary, #0056a3);
        }

        .kry-dropdown-item.as-danger {
            color: #dc2626;
        }

        .kry-dropdown-item.as-danger i {
            color: #dc2626;
        }

        .kry-dropdown-item.as-danger:hover {
            background: #fef2f2;
            color: #b91c1c;
        }

        /* Tombol trigger */
        .kry-nav-btn {
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
            padding: 0.45rem 0.55rem;
            font-size: 0.85rem;
            font-weight: 500;
            color: rgba(255,255,255,0.85);
            background: transparent;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            transition: all 0.2s ease;
            white-space: nowrap;
        }

        .kry-nav-btn:hover {
            color: #fff;
            background: rgba(255,255,255,0.12);
        }

        .kry-nav-btn i:first-child {
            font-size: 1rem;
            color: rgba(255,255,255,0.85);
        }

        .kry-nav-btn:hover i:first-child {
            color: #fff;
        }

        .kry-nav-btn .fa-chevron-down {
            font-size: 0.65rem;
            margin-left: 0.15rem;
            transition: transform 0.2s ease;
            color: rgba(255,255,255,0.6);
        }

        .kry-dropdown-wrap.open .kry-nav-btn .fa-chevron-down {
            transform: rotate(180deg);
        }

        /* ---- PROFIL PENGGUNA (KANAN) --------------------------------
           Hanya avatar (tanpa nama/jabatan di header) agar tidak
           memakan ruang tombol navbar lain. Identitas lengkap tetap
           tersedia di dropdown profil. */
        .kry-topbar-user {
            /* Konteks posisi dropdown notifikasi: menempel ke tepi kanan
               cluster header (sejajar avatar) agar tidak terpotong di
               layar kecil. */
            position: relative;
            display: flex;
            align-items: center;
            justify-content: flex-end;
            gap: 0.4rem;
            flex-shrink: 0;
            min-width: 0;
        }

        .kry-user-wrap {
            position: relative;
            flex-shrink: 0;
        }

        .kry-user-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 36px;
            height: 36px;
            padding: 0;
            background: rgba(255,255,255,0.12);
            border: 1px solid transparent;
            border-radius: 50%;
            cursor: pointer;
            transition: background 0.2s ease, border-color 0.2s ease;
        }

        .kry-user-btn:hover {
            background: rgba(255,255,255,0.22);
        }

        .kry-user-btn:focus-visible {
            outline: 2px solid #FFE600;
            outline-offset: 2px;
        }

        .kry-user-btn[aria-expanded="true"] {
            background: rgba(255,255,255,0.24);
            border-color: rgba(255,255,255,0.35);
        }

        /* ---- LONCENG NOTIFIKASI KUNJUNGAN TAMU ---- */
        .kry-notif-wrap {
            flex-shrink: 0;
        }

        /* Anchor menu ke .kry-topbar-user (bukan ke tombol lonceng) supaya
           panel rata kanan dan tetap utuh di viewport sempit. */
        .kry-dropdown-wrap.kry-notif-wrap {
            position: static;
        }

        .kry-notif-btn {
            position: relative;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 34px;
            height: 34px;
            padding: 0;
            border-radius: 50%;
            border: 1px solid var(--theme-btn-border);
            background: var(--theme-btn-bg);
            color: #fff;
            font-size: 0.9rem;
            line-height: 1;
            cursor: pointer;
            transition: background 0.2s ease, border-color 0.2s ease, transform 0.2s ease;
        }

        .kry-notif-btn:hover {
            background: rgba(255,255,255,0.24);
            border-color: rgba(255,255,255,0.45);
            transform: translateY(-1px);
        }

        .kry-notif-btn:focus-visible {
            outline: 2px solid #FFE600;
            outline-offset: 2px;
        }

        .kry-notif-btn[aria-expanded="true"] {
            background: rgba(255,255,255,0.24);
            border-color: rgba(255,255,255,0.45);
        }

        .kry-notif-badge {
            position: absolute;
            top: -4px;
            right: -4px;
            min-width: 17px;
            height: 17px;
            padding: 0 4px;
            border-radius: 999px;
            background: #ed1c24;
            color: #fff;
            font-size: 0.62rem;
            font-weight: 700;
            line-height: 17px;
            text-align: center;
            box-shadow: 0 0 0 2px var(--kry-topbar-bg, #0056a3);
        }

        .kry-notif-menu {
            left: auto;
            right: 0;
            width: 340px;
            max-width: calc(100vw - 1.5rem);
            padding: 0;
            overflow: hidden;
        }

        .kry-notif-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.5rem;
            padding: 0.7rem 0.9rem;
            background: var(--kry-primary, #0056a3);
            color: #fff;
            font-size: 0.8rem;
            font-weight: 600;
        }

        .kry-notif-head > span {
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
        }

        .kry-notif-readall {
            border: 0;
            padding: 0.25rem 0.5rem;
            border-radius: 6px;
            background: rgba(255,255,255,0.16);
            color: #fff;
            font-size: 0.7rem;
            font-weight: 600;
            cursor: pointer;
            transition: background 0.15s ease;
        }

        .kry-notif-readall:hover {
            background: rgba(255,255,255,0.3);
        }

        .kry-notif-list {
            max-height: 280px;
            overflow-y: auto;
        }

        .kry-notif-item {
            display: flex;
            align-items: flex-start;
            gap: 0.6rem;
            padding: 0.65rem 0.9rem;
            text-decoration: none;
            color: var(--ink-body, #334155);
            border-bottom: 1px solid var(--line-soft, #eef2f7);
            transition: background 0.15s ease;
        }

        .kry-notif-item:last-child {
            border-bottom: 0;
        }

        .kry-notif-item:hover {
            background: var(--panel-hover, #eef7fb);
        }

        .kry-notif-item.is-unread {
            background: rgba(0, 143, 168, 0.08);
        }

        .kry-notif-item.is-unread:hover {
            background: var(--panel-hover, #eef7fb);
        }

        .kry-notif-icon {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 32px;
            height: 32px;
            min-width: 32px;
            border-radius: 50%;
            background: rgba(0, 143, 168, 0.14);
            color: var(--kry-teal, #008fa8);
            font-size: 0.8rem;
        }

        .kry-notif-body {
            display: flex;
            flex-direction: column;
            gap: 2px;
            min-width: 0;
        }

        .kry-notif-name {
            font-size: 0.82rem;
            font-weight: 700;
            color: var(--ink-heading, #0f172a);
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .kry-notif-meta {
            font-size: 0.72rem;
            color: var(--ink-muted, #64748b);
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .kry-notif-time {
            font-size: 0.68rem;
            color: var(--ink-faint, #8494a8);
        }

        .kry-notif-time i {
            margin-right: 0.2rem;
        }

        .kry-notif-empty {
            padding: 1.5rem 1rem;
            text-align: center;
            color: var(--ink-muted, #64748b);
            font-size: 0.8rem;
        }

        .kry-notif-empty i {
            display: block;
            margin-bottom: 0.4rem;
            font-size: 1.3rem;
            color: #22c55e;
        }

        .kry-notif-foot {
            border-top: 1px solid var(--line-soft, #eef2f7);
        }

        .kry-notif-foot a {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.4rem;
            padding: 0.6rem;
            font-size: 0.78rem;
            font-weight: 600;
            color: var(--kry-primary, #0056a3);
            text-decoration: none;
        }

        .kry-notif-foot a:hover {
            background: var(--panel-hover, #eef7fb);
        }

        .kry-avatar {
            width: 32px;
            height: 32px;
            min-width: 32px;
            border-radius: 50%;
            background: #FFE600;
            color: var(--pln-blue-dark, #003d6b);
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            font-size: 0.85rem;
            letter-spacing: 0.5px;
            flex-shrink: 0;
        }

        .kry-user-btn .kry-avatar {
            width: 30px;
            height: 30px;
            min-width: 30px;
            font-size: 0.8rem;
        }

        /* ---- DROPDOWN PROFIL ---- */
        .kry-profile-menu {
            left: auto;
            right: 0;
            width: 290px;
            max-width: calc(100vw - 1.5rem);
            padding: 0.4rem;
        }

        .kry-profile-head {
            display: flex;
            align-items: flex-start;
            gap: 0.65rem;
            padding: 0.55rem 0.6rem 0.7rem;
            min-width: 0;
        }

        .kry-profile-head .kry-avatar {
            width: 38px;
            height: 38px;
            min-width: 38px;
            font-size: 0.9rem;
        }

        .kry-profile-ident {
            display: flex;
            flex-direction: column;
            gap: 2px;
            min-width: 0;
        }

        .kry-profile-name {
            font-size: 0.88rem;
            font-weight: 700;
            color: var(--ink-heading, #0f172a);
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .kry-profile-job,
        .kry-profile-mail {
            font-size: 0.72rem;
            color: var(--ink-muted, #64748b);
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .kry-profile-mail i {
            margin-right: 0.3rem;
            font-size: 0.68rem;
            color: var(--kry-teal, #008fa8);
        }

        /* ============================================
           DARK MODE
           ============================================ */
        html.theme-dark .kry-topbar {
            background: #1a3a5c;
        }

        html.theme-dark .kry-brand-text strong {
            color: #f0f4f8;
        }

        html.theme-dark .kry-brand-text small {
            color: rgba(240,244,248,0.6);
        }

        html.theme-dark .kry-nav-link {
            color: rgba(255,255,255,0.7);
        }

        html.theme-dark .kry-nav-link:hover {
            color: #fff;
            background: rgba(255,255,255,0.08);
        }

        html.theme-dark .kry-nav-link.active::after {
            background: #FFE600;
        }

        html.theme-dark .kry-user-btn {
            background: rgba(255,255,255,0.08);
        }

        html.theme-dark .kry-user-btn:hover {
            background: rgba(255,255,255,0.16);
        }

        html.theme-dark .kry-dropdown-divider {
            background: var(--line);
        }

        html.theme-dark .kry-dropdown-item.as-danger:hover {
            background: rgba(239, 68, 68, 0.16);
        }

        /* Notifikasi kunjungan tamu — kontras di mode gelap */
        html.theme-dark .kry-notif-badge {
            box-shadow: 0 0 0 2px #1a3a5c;
        }

        html.theme-dark .kry-notif-item {
            color: var(--ink-body);
            border-bottom-color: var(--line-soft);
        }

        html.theme-dark .kry-notif-item.is-unread {
            background: rgba(111, 203, 224, 0.10);
        }

        html.theme-dark .kry-notif-name {
            color: var(--ink-heading);
        }

        html.theme-dark .kry-notif-meta {
            color: var(--ink-muted);
        }

        html.theme-dark .kry-notif-time {
            color: var(--ink-faint);
        }

        html.theme-dark .kry-notif-icon {
            background: rgba(111, 203, 224, 0.16);
            color: var(--accent);
        }

        html.theme-dark .kry-notif-foot {
            border-top-color: var(--line-soft);
        }

        html.theme-dark .kry-notif-foot a {
            color: var(--accent);
        }

        /* ============================================
           RESPONSIF TOPBAR — desktop → tablet → HP
           Semua elemen memakai Flexbox dengan min-width: 0
           agar tidak ada yang meluber keluar viewport.
           ============================================ */
        @media (max-width: 1099.98px) {
            .kry-topbar-inner {
                flex-wrap: wrap;
                padding: 0.5rem 1.25rem;
                gap: 0.5rem 1rem;
            }
            .kry-brand { order: 1; }
            .kry-topbar-user { order: 2; margin-left: auto; }
            .kry-nav {
                order: 3;
                flex: 1 1 100%;
                width: 100%;
                justify-content: flex-start;
                flex-wrap: wrap;
                overflow: visible;
                row-gap: 0.15rem;
            }
            .kry-nav-link,
            .kry-nav-btn { padding: 0.4rem 0.5rem; font-size: 0.83rem; }
        }

        @media (max-width: 767.98px) {
            .kry-topbar-inner { padding: 0.55rem 1rem; gap: 0.45rem 0.75rem; }
            .kry-brand img { height: 30px; }
            .kry-brand-text small { display: none; }
            .kry-brand-text strong { font-size: 0.95rem; }
            .kry-nav { gap: 0.1rem; }
            .kry-nav-link,
            .kry-nav-btn { padding: 0.35rem 0.5rem; font-size: 0.8rem; }
            .kry-profile-menu { max-width: calc(100vw - 1.25rem); }
            .kry-notif-menu { max-width: calc(100vw - 1.25rem); }
        }

        @media (max-width: 575.98px) {
            .kry-brand-text { display: none; }
            .kry-user-btn { width: 34px; height: 34px; }
            .kry-user-btn .kry-avatar { width: 28px; height: 28px; min-width: 28px; font-size: 0.75rem; }
            .kry-notif-btn { width: 32px; height: 32px; }
            .kry-nav-link i,
            .kry-nav-btn i:first-child { display: none; }
        }
    </style>
    @endpush
    @stack('styles')
</head>
<body class="kry-body" data-partial-content=".kry-main">

    {{-- ================= TOPBAR ================= --}}
    <header class="kry-topbar">
        <div class="kry-container kry-topbar-inner">

            <a href="{{ route('karyawan.dashboard') }}" class="kry-brand">
                {{-- Emblem persegi logo-pln1.png — sama dengan logo hero
                     landing page publik (home.blade.php) & favicon --}}
                <img src="{{ asset('assets/images/logo-pln1.png') }}" alt="Logo PLN Nusantara Power"
                     onerror="this.style.display='none';" />
                <span class="kry-brand-text">
                    <strong>PLN Nusantara Power</strong>
                    <small>Portal {{ $karyawanUser['role'] ?? 'Karyawan' }}</small>
                </span>
            </a>

            @php
                /* Role Security tidak bertemu tamu — menu Kunjungan Tamu
                   dan tautan "Lihat semua kunjungan" disembunyikan. */
                $isSecurityPortal = strcasecmp((string) ($karyawanUser['role'] ?? ''), \App\Models\User::SECURITY_ROLE) === 0;
            @endphp
            <nav class="kry-nav" aria-label="Menu utama portal">
                <a href="{{ route('karyawan.dashboard') }}"
                   class="kry-nav-link {{ request()->routeIs('karyawan.dashboard') ? 'active' : '' }}">
                    <i class="fas fa-house"></i> Dashboard
                </a>
                <a href="{{ route('karyawan.informasi') }}"
                   class="kry-nav-link {{ request()->routeIs('karyawan.informasi*') ? 'active' : '' }}">
                    <i class="fas fa-bullhorn"></i> Informasi
                </a>
                <a href="{{ route('karyawan.link') }}"
                   class="kry-nav-link {{ request()->routeIs('karyawan.link') ? 'active' : '' }}">
                    <i class="fas fa-link"></i> Link Kerja
                </a>
                {{-- Kunjungan Tamu — khusus portal karyawan: daftar tamu
                     dari form registrasi publik yang menunjuk akun INI
                     sebagai orang yang ditemui. --}}
                @unless ($isSecurityPortal)
                <a href="{{ route('karyawan.kunjungan-tamu') }}"
                   class="kry-nav-link {{ request()->routeIs('karyawan.kunjungan-tamu') ? 'active' : '' }}">
                    <i class="fas fa-door-open"></i> Kunjungan Tamu
                </a>
                @endunless

                {{-- DROPDOWN AKSES ADMIN — muncul jika karyawan punya minimal
                     satu permission admin konten ATAU permission ekstra di
                     luar baseline (mis. users.view) yang membuka Panel Admin.
                     Setiap item di dalamnya tetap dijaga @can masing-masing,
                     sehingga menu tanpa permission tidak ikut tampil. --}}
                @php
                    /* Menu dropdown mengikuti permission akun (sama dengan
                       sidebar admin). Semua fitur yang dicentang pada role
                       muncul di sini; menu tanpa permission disembunyikan. */
                    $portalAdminMenus = [
                        ['permission' => 'dashboard.view', 'label' => 'Dashboard Admin', 'route' => 'admin.dashboard', 'icon' => 'fa-gauge-high'],
                        ['permission' => 'news.view', 'label' => 'Kelola Berita', 'route' => 'karyawan.news.index', 'icon' => 'fa-newspaper'],
                        ['permission' => 'news.create', 'label' => 'Buat Berita Baru', 'route' => 'karyawan.news.create', 'icon' => 'fa-plus'],
                        ['permission' => 'announcements.view', 'label' => 'Kelola Pengumuman', 'route' => 'karyawan.announcements.index', 'icon' => 'fa-bullhorn'],
                        ['permission' => 'announcements.create', 'label' => 'Buat Pengumuman', 'route' => 'karyawan.announcements.create', 'icon' => 'fa-plus'],
                        ['permission' => 'galleries.view', 'label' => 'Kelola Galeri', 'route' => 'karyawan.galeri.index', 'icon' => 'fa-images'],
                        ['permission' => 'tamu.view', 'label' => 'Data Tamu', 'route' => 'karyawan.tamu.index', 'icon' => 'fa-id-card'],
                        ['permission' => 'hari_libur.view', 'label' => 'Hari Libur', 'route' => 'karyawan.hari-libur.index', 'icon' => 'fa-calendar-xmark'],
                        ['permission' => 'users.view', 'label' => 'Pengguna', 'route' => 'karyawan.users.index', 'icon' => 'fa-users'],
                        ['permission' => 'work_links.view', 'label' => 'Link Kerja', 'route' => 'karyawan.work-links.index', 'icon' => 'fa-link'],
                        ['permission' => 'karyawan_data.view', 'label' => 'Data Karyawan', 'route' => 'karyawan.karyawan_data.index', 'icon' => 'fa-users-gear'],
                        ['permission' => 'master_bidang.view', 'label' => 'Master Bidang', 'route' => 'admin.master_bidang.index', 'icon' => 'fa-sitemap'],
                        ['permission' => 'master_jabatan.view', 'label' => 'Master Jabatan', 'route' => 'admin.master_jabatan.index', 'icon' => 'fa-user-tie'],
                        ['permission' => 'activity_logs.view', 'label' => 'Log Aktivitas', 'route' => 'admin.activity-logs.index', 'icon' => 'fa-clipboard-list'],
                        ['permission' => 'roles.view', 'label' => 'Role / Hak Akses', 'route' => 'admin.roles.index', 'icon' => 'fa-user-tag'],
                    ];
                    $portalAdminMenus = array_values(array_filter(
                        $portalAdminMenus,
                        fn ($item) => auth()->user()?->can($item['permission'])
                    ));
                @endphp
                @if (count($portalAdminMenus) > 0)
                <div class="kry-dropdown-wrap">
                    <button type="button" class="kry-nav-btn" id="adminAccessBtn"
                            aria-haspopup="true" aria-expanded="false" aria-label="Akses Admin">
                        <i class="fas fa-gauge-high"></i>
                        <span class="kry-nav-label">Akses Admin</span>
                        <i class="fas fa-chevron-down"></i>
                    </button>
                    <div class="kry-dropdown kry-dropdown-admin" id="adminAccessDropdown" role="menu">
                        <div class="kry-dropdown-header">
                            <i class="fas fa-lock-open"></i>
                            <span>Hak Akses Admin Anda</span>
                        </div>
                        <div class="kry-dropdown-divider"></div>
                        @foreach ($portalAdminMenus as $menu)
                            <a href="{{ route($menu['route']) }}"
                               class="kry-dropdown-item" role="menuitem">
                                <i class="fas {{ $menu['icon'] }}"></i> {{ $menu['label'] }}
                            </a>
                        @endforeach
                    </div>
                </div>
                @endif
            </nav>

            <div class="kry-topbar-user">
                {{-- LONCENG NOTIFIKASI KUNJUNGAN TAMU — badge jumlah belum
                     dibaca; dropdown berisi tamu terbaru + aksi baca. --}}
                @php
                    $notifData   = $karyawanNotifs ?? ['items' => [], 'unread_count' => 0];
                    $notifUnread = (int) ($notifData['unread_count'] ?? 0);
                @endphp
                <div class="kry-dropdown-wrap kry-notif-wrap">
                    <button type="button" class="kry-notif-btn" id="kryNotifBtn"
                            aria-haspopup="true" aria-expanded="false"
                            aria-controls="kryNotifDropdown"
                            title="Notifikasi"
                            aria-label="Notifikasi{{ $notifUnread > 0 ? ' — ' . $notifUnread . ' belum dibaca' : '' }}">
                        <i class="fas fa-bell" aria-hidden="true"></i>
                        <span class="kry-notif-badge" id="kryNotifBadge"
                              @if ($notifUnread === 0) hidden @endif>{{ $notifUnread > 99 ? '99+' : $notifUnread }}</span>
                    </button>

                    <div class="kry-dropdown kry-notif-menu" id="kryNotifDropdown"
                         role="menu" aria-labelledby="kryNotifBtn">
                        <div class="kry-notif-head">
                            <span><i class="fas fa-bell" aria-hidden="true"></i> Notifikasi</span>
                            <button type="button" class="kry-notif-readall" id="kryNotifReadAll"
                                    @if ($notifUnread === 0) hidden @endif>
                                Tandai semua dibaca
                            </button>
                        </div>
                        <div class="kry-notif-list" id="kryNotifList">
                            @forelse ($notifData['items'] as $notif)
                                <a href="{{ $notif['url'] }}"
                                   class="kry-notif-item {{ $notif['unread'] ? 'is-unread' : '' }}"
                                   role="menuitem" data-notif-id="{{ $notif['id'] }}">
                                    <span class="kry-notif-icon" aria-hidden="true"><i class="fas {{ ['berita' => 'fa-newspaper', 'pengumuman' => 'fa-bullhorn', 'link' => 'fa-link'][$notif['type'] ?? 'tamu'] ?? 'fa-user-clock' }}"></i></span>
                                    <span class="kry-notif-body">
                                        <span class="kry-notif-name">{{ $notif['nama'] }}</span>
                                        <span class="kry-notif-meta">{{ $notif['instansi'] }}@if ($notif['keperluan'] !== '') · {{ \Illuminate\Support\Str::limit($notif['keperluan'], 60) }}@endif</span>
                                        <span class="kry-notif-time"><i class="far fa-clock" aria-hidden="true"></i>{{ $notif['waktu'] }}</span>
                                    </span>
                                </a>
                            @empty
                                <div class="kry-notif-empty">
                                    <i class="fas fa-circle-check" aria-hidden="true"></i>
                                    <div>Belum ada notifikasi.</div>
                                </div>
                            @endforelse
                        </div>
                        @unless ($isSecurityPortal)
                        <div class="kry-notif-foot">
                            <a href="{{ route('karyawan.kunjungan-tamu') }}">
                                Lihat semua kunjungan <i class="fas fa-arrow-right" aria-hidden="true"></i>
                            </a>
                        </div>
                        @endunless
                    </div>
                </div>

                {{-- Tema terang/gelap — preferensi tersimpan per pengguna. --}}
                <button type="button" class="kry-theme-btn" data-theme-toggle
                        aria-pressed="false" title="Mode terang aktif — klik untuk mode gelap"
                        aria-label="Aktifkan mode gelap">
                    <i class="fas fa-moon" data-theme-icon></i>
                </button>

                <div class="kry-dropdown-wrap kry-user-wrap">
                    <button type="button" class="kry-user-btn" id="kryUserMenuBtn"
                            aria-haspopup="true" aria-expanded="false"
                            aria-controls="kryUserDropdown"
                            aria-label="Menu akun {{ $karyawanUser['name'] }}"
                            title="{{ $karyawanUser['name'] }} — {{ $karyawanUser['jabatan'] }}">
                        <span class="kry-avatar" aria-hidden="true">{{ $karyawanUser['initials'] }}</span>
                    </button>

                    <div class="kry-dropdown kry-profile-menu" id="kryUserDropdown"
                         role="menu" aria-labelledby="kryUserMenuBtn">
                        {{-- Identitas lengkap — tetap terbaca walau nama di
                             topbar ter-truncate. --}}
                        <div class="kry-profile-head">
                            <span class="kry-avatar" aria-hidden="true">{{ $karyawanUser['initials'] }}</span>
                            <span class="kry-profile-ident">
                                <span class="kry-profile-name">{{ $karyawanUser['name'] }}</span>
                                <span class="kry-profile-job">{{ $karyawanUser['jabatan'] }}</span>
                                <span class="kry-profile-mail">
                                    <i class="fas fa-envelope" aria-hidden="true"></i>{{ $karyawanUser['email'] }}
                                </span>
                            </span>
                        </div>
                        <div class="kry-dropdown-divider"></div>
                        <a href="{{ route('karyawan.profil') }}" class="kry-dropdown-item" role="menuitem">
                            <i class="fas fa-user" aria-hidden="true"></i> Profil Saya
                        </a>
                        <div class="kry-dropdown-divider"></div>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="kry-dropdown-item as-danger" role="menuitem">
                                <i class="fas fa-right-from-bracket" aria-hidden="true"></i> Logout
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </header>

    {{-- ================= KONTEN ================= --}}
    <main class="kry-main">
        <div class="kry-container">

            @if (session('success'))
                <div class="kry-alert kry-alert-success" role="status">
                    <i class="fas fa-circle-check"></i> {{ session('success') }}
                </div>
            @endif

            @if (session('warning'))
                <div class="kry-alert kry-alert-warning" role="status">
                    <i class="fas fa-circle-info"></i> {{ session('warning') }}
                </div>
            @endif

            @yield('content')
        </div>
    </main>

    {{-- ================= FOOTER ================= --}}
    <footer class="kry-footer">
        <div class="kry-container kry-footer-inner">
            <span>&copy; {{ date('Y') }} PLN Nusantara Power — UP PLTU Indramayu</span>
            <span>Portal Karyawan &middot; akses internal</span>
        </div>
    </footer>            <script>
        (function () {
            var userBtn = document.getElementById('kryUserMenuBtn');
            var userDD  = document.getElementById('kryUserDropdown');
            var adminBtn = document.getElementById('adminAccessBtn');
            var adminDD  = document.getElementById('adminAccessDropdown');
            var notifBtn = document.getElementById('kryNotifBtn');
            var notifDD  = document.getElementById('kryNotifDropdown');

            function closeNotifDD() {
                if (notifDD) {
                    notifDD.classList.remove('open');
                    if (notifBtn) notifBtn.setAttribute('aria-expanded', 'false');
                }
            }

            function closeUserDD() {
                if (userDD) {
                    userDD.classList.remove('open');
                    if (userBtn) userBtn.setAttribute('aria-expanded', 'false');
                }
            }

            function closeAdminDD() {
                if (adminDD) {
                    adminDD.classList.remove('open');
                    if (adminBtn) adminBtn.setAttribute('aria-expanded', 'false');
                }
            }

            function closeAllDD() {
                closeUserDD();
                closeAdminDD();
                closeNotifDD();
            }

            // Toggle user menu
            if (userBtn && userDD) {
                userBtn.addEventListener('click', function (e) {
                    e.stopPropagation();
                    var willOpen = !userDD.classList.contains('open');
                    userDD.classList.toggle('open', willOpen);
                    userBtn.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
                    // Mutually exclusive: hanya satu dropdown terbuka.
                    if (willOpen) {
                        closeAdminDD();
                        closeNotifDD();
                    }
                });
            }

            // Memilih item menu → tutup dropdown (navigasi tetap berjalan).
            if (userDD) {
                userDD.querySelectorAll('a, button').forEach(function (el) {
                    el.addEventListener('click', closeUserDD);
                });
            }

            // Toggle admin access dropdown
            if (adminBtn && adminDD) {
                adminBtn.addEventListener('click', function (e) {
                    e.stopPropagation();
                    var willOpen = !adminDD.classList.contains('open');
                    adminDD.classList.toggle('open', willOpen);
                    adminBtn.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
                    // Mutually exclusive: hanya satu dropdown terbuka.
                    if (willOpen) {
                        closeUserDD();
                        closeNotifDD();
                    }
                });
            }

            // Close all dropdowns on outside click
            document.addEventListener('click', function (e) {
                if (adminDD && !adminDD.contains(e.target) && e.target !== adminBtn) closeAdminDD();
                if (userDD && !userDD.contains(e.target) && e.target !== userBtn) closeUserDD();
            });

            // Close on Escape
            document.addEventListener('keydown', function (e) {
                if (e.key === 'Escape') closeAllDD();
            });

            // Close on window resize (mobile -> desktop transition)
            window.addEventListener('resize', function () {
                closeAllDD();
            });
        })();
    </script>

    {{-- ============================================================
         LONCENG NOTIFIKASI KUNJUNGAN TAMU
         ------------------------------------------------------------
         - Badge = jumlah notifikasi belum dibaca.
         - Membuka dropdown menyegarkan daftar dari server (JSON).
         - "Baca semua" menandai seluruh notifikasi akun ini.
         - Klik satu item menandai item itu dibaca lalu membuka
           halaman Kunjungan Tamu (tautan tetap berjalan tanpa JS).
         ============================================================ --}}
    <script>
        (function () {
            'use strict';

            var btn    = document.getElementById('kryNotifBtn');
            var dd     = document.getElementById('kryNotifDropdown');
            var badge  = document.getElementById('kryNotifBadge');
            var list   = document.getElementById('kryNotifList');
            var readAll = document.getElementById('kryNotifReadAll');

            if (!btn || !dd) return;

            var POLL_URL     = '{{ route('karyawan.notifikasi.index') }}';
            var READ_ALL_URL = '{{ route('karyawan.notifikasi.baca-semua') }}';
            var READ_URL_TPL = '{{ route('karyawan.notifikasi.baca', ['notifikasi' => '__ID__']) }}';
            var CSRF = document.querySelector('meta[name="csrf-token"]')?.content || '';

            function escapeHtml(str) {
                return String(str).replace(/[&<>"']/g, function (c) {
                    return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
                });
            }

            function applyUnread(count) {
                count = Math.max(0, parseInt(count, 10) || 0);

                if (badge) {
                    badge.hidden = count === 0;
                    badge.textContent = count > 99 ? '99+' : String(count);
                }

                if (readAll) readAll.hidden = count === 0;
            }

            function renderItems(items) {
                if (!list) return;

                items = (items || []).slice(0, 4);

                if (!items.length) {
                    list.innerHTML = '<div class="kry-notif-empty">' +
                        '<i class="fas fa-circle-check" aria-hidden="true"></i>' +
                        '<div>Belum ada notifikasi.</div></div>';
                    return;
                }

                var iconMap = { tamu: 'fa-user-clock', berita: 'fa-newspaper', pengumuman: 'fa-bullhorn', link: 'fa-link' };

                list.innerHTML = items.map(function (n) {
                    var meta = escapeHtml(n.instansi || '');
                    if (n.keperluan) {
                        meta += ' · ' + escapeHtml(String(n.keperluan).slice(0, 60));
                    }
                    var icon = iconMap[n.type] || iconMap.tamu;

                    return '<a href="' + escapeHtml(n.url) + '" class="kry-notif-item ' +
                            (n.unread ? 'is-unread' : '') + '" role="menuitem" data-notif-id="' + escapeHtml(n.id) + '">' +
                        '<span class="kry-notif-icon" aria-hidden="true"><i class="fas ' + icon + '"></i></span>' +
                        '<span class="kry-notif-body">' +
                            '<span class="kry-notif-name">' + escapeHtml(n.nama) + '</span>' +
                            '<span class="kry-notif-meta">' + meta + '</span>' +
                            '<span class="kry-notif-time"><i class="far fa-clock" aria-hidden="true"></i>' +
                                escapeHtml(n.waktu) + '</span>' +
                        '</span>' +
                    '</a>';
                }).join('');
            }

            function refresh() {
                fetch(POLL_URL, {
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json'
                    }
                })
                    .then(function (res) { return res.ok ? res.json() : null; })
                    .then(function (data) {
                        if (!data) return;
                        applyUnread(data.unread_count || 0);
                        renderItems(data.items || []);
                    })
                    .catch(function () { /* diam: daftar server-side tetap tampil */ });
            }

            function close() {
                dd.classList.remove('open');
                btn.setAttribute('aria-expanded', 'false');
            }

            // Tutup dropdown navbar lain (profil pengguna / akses admin)
            // saat lonceng notifikasi dibuka — hanya satu yang terbuka.
            function closeOtherDropdowns() {
                ['kryUserDropdown', 'adminAccessDropdown'].forEach(function (id) {
                    var panel = document.getElementById(id);
                    if (!panel) return;
                    panel.classList.remove('open');

                    var trigger = id === 'kryUserDropdown'
                        ? document.getElementById('kryUserMenuBtn')
                        : document.getElementById('adminAccessBtn');
                    if (trigger) trigger.setAttribute('aria-expanded', 'false');
                });
            }

            btn.addEventListener('click', function (e) {
                e.stopPropagation();

                var willOpen = !dd.classList.contains('open');
                dd.classList.toggle('open', willOpen);
                btn.setAttribute('aria-expanded', willOpen ? 'true' : 'false');

                if (willOpen) {
                    closeOtherDropdowns();
                    refresh();
                }
            });

            if (readAll) {
                readAll.addEventListener('click', function (e) {
                    e.preventDefault();
                    e.stopPropagation();

                    applyUnread(0);
                    if (list) {
                        list.querySelectorAll('.kry-notif-item').forEach(function (item) {
                            item.classList.remove('is-unread');
                        });
                    }

                    fetch(READ_ALL_URL, {
                        method: 'POST',
                        headers: {
                            'X-Requested-With': 'XMLHttpRequest',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': CSRF
                        }
                    }).then(function (res) {
                        if (!res.ok) refresh();
                    }).catch(function () { refresh(); });
                });
            }

            // Klik satu notifikasi: tandai dibaca, lalu ikuti tautan
            // tujuan item (tamu/berita/pengumuman/link kerja).
            if (list) {
                list.addEventListener('click', function (e) {
                    var item = e.target.closest ? e.target.closest('.kry-notif-item') : null;
                    if (!item) return;

                    var id = item.getAttribute('data-notif-id');
                    if (!id) return;

                    var wasUnread = item.classList.contains('is-unread');
                    item.classList.remove('is-unread');
                    if (wasUnread) {
                        applyUnread((parseInt(badge ? badge.textContent : '0', 10) || 0) - 1);
                    }

                    fetch(READ_URL_TPL.replace('__ID__', encodeURIComponent(id)), {
                        method: 'POST',
                        headers: {
                            'X-Requested-With': 'XMLHttpRequest',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': CSRF
                        },
                        keepalive: true
                    }).then(function (res) {
                        return res.ok ? res.json() : null;
                    }).then(function (data) {
                        if (data && typeof data.unread_count === 'number') {
                            applyUnread(data.unread_count);
                        }
                    }).catch(function () { /* biarkan state optimistis; refresh saat dibuka */ });
                });
            }

            document.addEventListener('click', function (e) {
                if (!dd.contains(e.target) && !btn.contains(e.target)) close();
            });

            document.addEventListener('keydown', function (e) {
                if (e.key === 'Escape') close();
            });

            window.addEventListener('resize', close);

            // Polling ringan agar badge & daftar tetap segar selama tab aktif,
            // serta sinkron setelah halaman berubah lewat client-side router.
            var timer = null;
            var INTERVAL = 60000;

            function stopPolling() {
                if (timer) {
                    clearInterval(timer);
                    timer = null;
                }
            }

            function startPolling() {
                stopPolling();
                if (document.hidden) return;
                refresh();
                timer = setInterval(refresh, INTERVAL);
            }

            startPolling();
            document.addEventListener('pt:after-swap', refresh);
            document.addEventListener('visibilitychange', function () {
                if (document.hidden) stopPolling();
                else startPolling();
            });
            window.addEventListener('online', refresh);
            window.addEventListener('pagehide', stopPolling);
        })();
    </script>

    {{-- SweetAlert2 + helper notifikasi bersama (dialog konfirmasi &
         notifikasi seragam dengan panel admin, tanpa alert/confirm
         bawaan browser). --}}
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script src="{{ asset('js/swal-helper.js') }}"></script>

    {{-- Datepicker global: inisialisasi otomatis seluruh input
         <x-date-picker /> maupun input class=".datepicker". --}}
    <script src="{{ asset('js/date-picker.js') }}?v={{ @filemtime(public_path('js/date-picker.js')) }}" defer></script>

    {{-- Engine tema bersama (localStorage + cookie + preferensi sistem). --}}
    <script src="{{ asset('js/theme.js') }}?v={{ @filemtime(public_path('js/theme.js')) }}" defer></script>

    {{-- Client-side router: pindah halaman tanpa reload layout,
         cache memori per halaman, micro-transition 60ms --}}
    <script src="{{ asset('js/router.js') }}" defer></script>

    @stack('vendor_scripts')
    @stack('scripts')
</body>
</html>
@endif
