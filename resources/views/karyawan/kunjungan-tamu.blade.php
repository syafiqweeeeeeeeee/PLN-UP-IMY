@extends('layouts.karyawan')

@section('title', 'Kunjungan Tamu — Portal Karyawan')

@push('styles')
<style>
    /* ============================================
       KUNJUNGAN TAMU — PORTAL KARYAWAN
       Daftar registrasi tamu dari form publik yang
       menunjuk akun ini sebagai "Orang yang Ditemui".
       Struktur selaras karyawan/tamu/index (header +
       stats, filter bar, tabel, pagination).

       SATU-SATUNYA aksi tulis: Setujui / Batalkan
       (hanya bila status masih "Menunggu"). Setelah
       diproses Admin ATAU karyawan sendiri, tombol
       hilang dan berganti menjadi LOG aktivitas.
       ============================================ */

    .kt-page-header {
        background: var(--kry-card);
        border: 1px solid var(--kry-line);
        border-radius: var(--kry-radius);
        padding: 1.5rem 1.75rem;
        margin-bottom: 1.25rem;
    }
    .kt-page-header .header-row {
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 1rem;
    }
    .kt-page-header .header-left h5 {
        font-size: 1.1rem;
        font-weight: 800;
        color: var(--kry-teal-deep);
        margin: 0 0 0.2rem;
    }
    .kt-page-header .header-left p {
        font-size: 0.8rem;
        color: var(--kry-muted);
        margin: 0;
    }
    .kt-breadcrumb {
        display: flex;
        align-items: center;
        gap: 0.5rem;
        font-size: 0.75rem;
        color: var(--kry-muted);
        margin-bottom: 0.6rem;
    }
    .kt-breadcrumb a { color: var(--kry-teal); text-decoration: none; }
    .kt-breadcrumb a:hover { text-decoration: underline; }

    .kt-scope-chip {
        display: inline-flex;
        align-items: center;
        gap: 0.45rem;
        background: rgba(0, 86, 163, 0.08);
        border: 1px solid rgba(0, 86, 163, 0.2);
        color: var(--kry-teal-deep);
        border-radius: 999px;
        padding: 0.35rem 0.85rem;
        font-size: 0.76rem;
        font-weight: 600;
    }
    .kt-scope-chip i { color: var(--kry-teal); }

    /* Stats */
    .kt-stats-row {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
        gap: 0.75rem;
        margin-top: 1.25rem;
    }
    .kt-stat-card {
        background: var(--kry-bg);
        border: 1px solid var(--kry-line);
        border-radius: 12px;
        padding: 0.9rem 1.1rem;
        display: flex;
        align-items: center;
        gap: 0.85rem;
        transition: border-color 0.2s ease;
    }
    .kt-stat-card:hover { border-color: var(--kry-teal); }
    .kt-stat-card .stat-icon {
        width: 40px;
        height: 40px;
        border-radius: 10px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 0.95rem;
        color: #fff;
        flex-shrink: 0;
    }
    .kt-stat-card .stat-icon.blue  { background: linear-gradient(135deg, var(--kry-teal), var(--kry-teal-dark)); }
    .kt-stat-card .stat-icon.amber { background: linear-gradient(135deg, #f59e0b, #d97706); }
    .kt-stat-card .stat-icon.green { background: linear-gradient(135deg, #22c55e, #16a34a); }
    .kt-stat-card .stat-icon.red   { background: linear-gradient(135deg, #ef4444, #dc2626); }
    .kt-stat-card .stat-label {
        font-size: 0.72rem;
        font-weight: 600;
        color: var(--kry-muted);
        text-transform: uppercase;
        letter-spacing: 0.5px;
    }
    .kt-stat-card .stat-value {
        font-size: 1.3rem;
        font-weight: 800;
        color: var(--kry-teal-deep);
        line-height: 1.1;
    }

    /* Filter bar — pola tamu-filter-bar */
    .kt-filter-bar {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 0.6rem;
        background: var(--kry-card);
        border: 1px solid var(--kry-line);
        border-radius: var(--kry-radius);
        padding: 0.7rem 1rem;
        margin-bottom: 1rem;
    }
    .kt-filter-bar input,
    .kt-filter-bar select {
        border: 1px solid var(--kry-line);
        background: var(--kry-bg);
        color: var(--kry-text, inherit);
        border-radius: 8px;
        padding: 0.5rem 0.75rem;
        font-size: 0.82rem;
        outline: none;
    }
    .kt-filter-bar input:focus,
    .kt-filter-bar select:focus { border-color: var(--kry-teal); }
    .kt-filter-divider { width: 1px; height: 24px; background: var(--kry-line); }
    .kt-filter-count { font-size: 0.76rem; color: var(--kry-muted); white-space: nowrap; }

    /* Tabel */
    .kt-table-wrap {
        background: var(--kry-card);
        border: 1px solid var(--kry-line);
        border-radius: var(--kry-radius);
        overflow-x: auto;
    }
    .kt-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 0.82rem;
        min-width: 900px;
        table-layout: fixed;
    }
    .kt-table thead th {
        text-align: left;
        font-size: 0.7rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        color: var(--kry-muted);
        padding: 0.75rem 0.9rem;
        border-bottom: 1px solid var(--kry-line);
        background: var(--kry-bg);
        white-space: normal;
        line-height: 1.35;
    }
    .kt-table thead th.text-center { text-align: center; }
    .kt-table tbody td {
        padding: 0.75rem 0.9rem;
        border-bottom: 1px solid var(--kry-line);
        vertical-align: middle;
        overflow-wrap: anywhere;
    }
    .kt-table tbody td.text-center { text-align: center; }
    .kt-table tbody tr:last-child td { border-bottom: none; }
    .kt-table tbody tr:hover { background: rgba(0, 0, 0, 0.015); }
    html.theme-dark .kt-table tbody tr:hover { background: rgba(255, 255, 255, 0.03); }

    .kt-guest-name { font-weight: 700; color: var(--kry-teal-deep); }
    .kt-guest-meta { font-size: 0.74rem; color: var(--kry-muted); margin-top: 2px; }
    .kt-guest-meta a { color: var(--kry-teal); text-decoration: none; }
    .kt-guest-meta a:hover { text-decoration: underline; }

    .kt-jadwal-chip {
        display: inline-flex;
        align-items: center;
        gap: 0.4rem;
        background: rgba(0, 86, 163, 0.08);
        border: 1px solid rgba(0, 86, 163, 0.18);
        color: var(--kry-teal-deep);
        border-radius: 8px;
        padding: 0.3rem 0.6rem;
        font-size: 0.75rem;
        font-weight: 600;
        white-space: nowrap;
    }

    .kt-tujuan-line {
        display: flex;
        align-items: center;
        gap: 0.45rem;
        font-size: 0.78rem;
        margin-bottom: 2px;
    }
    .kt-tujuan-line i { width: 14px; color: var(--kry-muted); text-align: center; }
    .kt-keperluan {
        display: block;
        font-size: 0.76rem;
        color: var(--kry-muted);
        margin-top: 4px;
    }

    /* Badge status — pola .tamu-badge */
    .kt-badge {
        display: inline-flex;
        align-items: center;
        gap: 0.35rem;
        border-radius: 999px;
        padding: 0.28rem 0.7rem;
        font-size: 0.72rem;
        font-weight: 700;
        white-space: nowrap;
    }
    .kt-badge i { font-size: 0.5rem; }
    .kt-badge.menunggu  { background: #fef3c7; color: #b45309; }
    .kt-badge.disetujui { background: #dcfce7; color: #15803d; }
    .kt-badge.ditolak   { background: #fee2e2; color: #dc2626; }
    .kt-badge.selesai   { background: #f1f5f9; color: #64748b; }
    html.theme-dark .kt-badge.menunggu  { background: rgba(180, 83, 9, 0.25); color: #fcd34d; }
    html.theme-dark .kt-badge.disetujui { background: rgba(22, 163, 74, 0.25); color: #86efac; }
    html.theme-dark .kt-badge.ditolak   { background: rgba(220, 38, 38, 0.25); color: #fca5a5; }
    html.theme-dark .kt-badge.selesai   { background: rgba(100, 116, 139, 0.25); color: #cbd5e1; }

    .kt-doc-chip {
        display: inline-flex;
        align-items: center;
        gap: 0.35rem;
        background: rgba(0, 86, 163, 0.08);
        border: 1px solid rgba(0, 86, 163, 0.2);
        color: var(--kry-teal-deep);
        border-radius: 8px;
        padding: 0.3rem 0.6rem;
        font-size: 0.74rem;
        font-weight: 600;
        text-decoration: none;
    }
    .kt-doc-chip:hover { background: rgba(0, 86, 163, 0.14); }
    .kt-doc-empty { color: var(--kry-muted); opacity: 0.5; }

    .kt-wa-link { color: #16a34a; text-decoration: none; font-size: 0.76rem; }
    .kt-wa-link:hover { text-decoration: underline; }

    .kt-empty {
        text-align: center;
        padding: 3rem 1rem;
        color: var(--kry-muted);
    }
    .kt-empty .empty-icon {
        width: 56px;
        height: 56px;
        margin: 0 auto 0.75rem;
        border-radius: 50%;
        background: var(--kry-bg);
        border: 1px solid var(--kry-line);
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.3rem;
        color: var(--kry-teal);
    }
    .kt-empty h6 { font-weight: 700; color: var(--kry-teal-deep); margin: 0 0 0.3rem; }
    .kt-empty p { font-size: 0.8rem; margin: 0; max-width: 420px; margin-inline: auto; }

    /* Kolom aksi — tombol hanya saat status "Menunggu" */
    .kt-aksi { min-width: 0; }
    .kt-aksi-btns { display: flex; justify-content: center; gap: 0.4rem; flex-wrap: wrap; }
    .kt-act-btn {
        display: inline-flex;
        align-items: center;
        gap: 0.35rem;
        border: 1px solid transparent;
        border-radius: 8px;
        padding: 0.35rem 0.7rem;
        font-size: 0.74rem;
        font-weight: 700;
        cursor: pointer;
        transition: filter .15s ease, box-shadow .15s ease;
    }
    .kt-act-btn:hover { filter: brightness(0.95); box-shadow: 0 2px 6px rgba(0,0,0,.12); }
    .kt-act-btn.approve { background: #dcfce7; color: #15803d; border-color: #bbf7d0; }
    .kt-act-btn.cancel  { background: #fee2e2; color: #dc2626; border-color: #fecaca; }
    html.theme-dark .kt-act-btn.approve { background: rgba(22,163,74,.25); color: #86efac; border-color: rgba(22,163,74,.4); }
    html.theme-dark .kt-act-btn.cancel  { background: rgba(220,38,38,.25); color: #fca5a5; border-color: rgba(220,38,38,.4); }

    /* Log aktivitas verifikasi — pengganti tombol setelah diproses */
    .kt-verify-log {
        display: block;
        text-align: left;
        font-size: 0.73rem;
        line-height: 1.5;
        color: var(--kry-muted);
        background: var(--kry-bg);
        border: 1px dashed var(--kry-line);
        border-radius: 8px;
        padding: 0.45rem 0.6rem;
    }
    .kt-verify-log i { margin-right: 0.25rem; }
    .kt-verify-log.approved i { color: #16a34a; }
    .kt-verify-log.cancelled i { color: #dc2626; }
    .kt-verify-log strong { color: var(--kry-teal-deep); font-weight: 700; }

    /* Kolom ringkas tabel kunjungan (6 kolom) */
    .kt-table th.col-nama     { width: 20%; }
    .kt-table th.col-instansi { width: 17%; }
    .kt-table th.col-jumlah   { width: 11%; }
    .kt-table th.col-bidang   { width: 17%; }
    .kt-table th.col-status   { width: 13%; }
    .kt-table th.col-aksi     { width: 22%; }
    .kt-table td.col-nama .kt-guest-name { display: block; }
    .kt-table .kt-cell-empty { color: var(--kry-muted); }

    .kt-wa-link { display: inline-flex; align-items: center; gap: 0.3rem; font-weight: 600; white-space: nowrap; }

    /* Tombol Detail (ikon mata) + aksi baris */
    .kt-detail-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 32px;
        height: 32px;
        border-radius: 8px;
        border: none;
        background: #eff6ff;
        color: #2563eb;
        font-size: 0.78rem;
        cursor: pointer;
        transition: background 0.15s ease;
    }
    .kt-detail-btn:hover { background: #dbeafe; }
    html.theme-dark .kt-detail-btn { background: rgba(37, 99, 235, 0.2); color: #93c5fd; }

    /* ===== Modal (pola sama dengan modal admin) ===== */
    .tamu-modal-overlay {
        position: fixed;
        inset: 0;
        background: rgba(15, 23, 42, 0.55);
        backdrop-filter: blur(2px);
        display: none;
        align-items: center;
        justify-content: center;
        z-index: 1055;
        padding: 1.25rem;
    }
    .tamu-modal-overlay.show { display: flex; }
    .tamu-modal {
        background: var(--kry-card, #fff);
        border-radius: 16px;
        width: 100%;
        max-width: 460px;
        max-height: 90vh;
        overflow-y: auto;
        box-shadow: 0 20px 60px rgba(0,0,0,0.3);
        animation: ktModalIn 0.2s ease both;
    }
    .tamu-modal.modal-lg { max-width: 620px; }
    @keyframes ktModalIn {
        from { opacity: 0; transform: translateY(14px) scale(0.98); }
        to   { opacity: 1; transform: translateY(0) scale(1); }
    }
    .tamu-modal-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: 1rem 1.25rem;
        border-bottom: 1px solid var(--kry-line);
    }
    .tamu-modal-header h6 {
        font-weight: 700;
        font-size: 0.92rem;
        color: var(--kry-teal-deep);
        margin: 0;
        display: flex;
        align-items: center;
        gap: 0.5rem;
    }
    .tamu-modal-close {
        background: #f1f5f9;
        border: none;
        width: 30px;
        height: 30px;
        border-radius: 8px;
        color: #64748b;
        cursor: pointer;
        display: flex;
        align-items: center;
        justify-content: center;
        transition: all 0.15s ease;
    }
    .tamu-modal-close:hover { background: #e2e8f0; color: #dc2626; }
    .tamu-modal-body { padding: 1.25rem; }

    /* Detail rows modal Detail Tamu */
    .detail-list { display: grid; gap: 0; }
    .detail-row {
        display: grid;
        grid-template-columns: 140px 1fr;
        gap: 0.75rem;
        padding: 0.55rem 0;
        border-bottom: 1px dashed var(--kry-line);
        font-size: 0.83rem;
    }
    .detail-row:last-child { border-bottom: none; }
    .detail-row dt { color: var(--kry-muted); font-weight: 600; }
    .detail-row dd { margin: 0; color: var(--kry-text, inherit); font-weight: 500; word-break: break-word; }
    .wa-chat-link {
        display: inline-flex;
        align-items: center;
        gap: 0.3rem;
        color: #16a34a;
        font-weight: 600;
        text-decoration: none;
    }
    .wa-chat-link:hover { color: #128a3e; text-decoration: underline; }
    .mailto-link {
        display: inline-flex;
        align-items: center;
        gap: 0.35rem;
        color: #2563eb;
        text-decoration: none;
        word-break: break-all;
    }
    .mailto-link:hover { color: #1d4ed8; text-decoration: underline; }
    .tamu-modal-body .btn-corp { text-decoration: none; }
</style>
@endpush

@section('content')

    <div class="kt-breadcrumb">
        <a href="{{ route('karyawan.dashboard') }}">Dashboard</a>  /  Kunjungan Tamu
    </div>

    {{-- ============================================
         HEADER + STATS
         ============================================ --}}
    <div class="kt-page-header">
        <div class="header-row">
            <div class="header-left">
                <h5><i class="fas fa-door-open"></i> Kunjungan Tamu</h5>
                <p>Tamu yang menemui Anda — setujui atau batalkan sebelum diproses Admin.</p>
            </div>
            <span class="kt-scope-chip" title="Hanya tamu yang menyebut nama akun Anda">
                <i class="fas fa-user-shield"></i> Khusus: {{ $user->name }}
            </span>
        </div>

        <div class="kt-stats-row">
            <div class="kt-stat-card">
                <div class="stat-icon blue"><i class="fas fa-door-open"></i></div>
                <div>
                    <div class="stat-label">Total Kunjungan</div>
                    <div class="stat-value">{{ $stats['total'] }}</div>
                </div>
            </div>
            <div class="kt-stat-card">
                <div class="stat-icon amber"><i class="fas fa-hourglass-half"></i></div>
                <div>
                    <div class="stat-label">Menunggu Verifikasi</div>
                    <div class="stat-value">{{ $stats['menunggu'] }}</div>
                </div>
            </div>
            <div class="kt-stat-card">
                <div class="stat-icon green"><i class="fas fa-circle-check"></i></div>
                <div>
                    <div class="stat-label">Disetujui</div>
                    <div class="stat-value">{{ $stats['disetujui'] }}</div>
                </div>
            </div>
            <div class="kt-stat-card">
                <div class="stat-icon red"><i class="fas fa-circle-xmark"></i></div>
                <div>
                    <div class="stat-label">Ditolak</div>
                    <div class="stat-value">{{ $stats['ditolak'] }}</div>
                </div>
            </div>
        </div>
    </div>

    @if (session('error'))
        <div class="kry-alert" style="background:#fef2f2; border:1px solid #fecaca; color:#dc2626;" role="status">
            <i class="fas fa-circle-exclamation"></i> {{ session('error') }}
        </div>
    @endif
    @if ($errors->any())
        <div class="kry-alert" style="background:#fef2f2; border:1px solid #fecaca; color:#dc2626;" role="status">
            <i class="fas fa-circle-exclamation"></i>
            <span>
                <strong>Verifikasi belum bisa diproses — periksa kembali:</strong>
                <ul style="margin:0.3rem 0 0; padding-left:1.2rem; font-weight:500;">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </span>
        </div>
    @endif

    {{-- ============================================
         FILTER BAR (tanggal & status saja — fitur
         pencarian dihapus agar ringan untuk DB)
         ============================================ --}}
    <form class="kt-filter-bar" method="GET" action="{{ route('karyawan.kunjungan-tamu') }}">
        <x-date-picker name="dari" :value="request('dari')" size="sm" placeholder="Dari tanggal"
                       title="Tanggal kunjungan dari" :clearable="true" />
        <span class="kt-filter-count">s/d</span>
        <x-date-picker name="sampai" :value="request('sampai')" size="sm" placeholder="Sampai tanggal"
                       title="Tanggal kunjungan sampai" :clearable="true" />
        <select name="status" title="Status verifikasi">
            <option value="">Semua Status</option>
            <option value="menunggu" @selected(request('status') === 'menunggu')>Menunggu Verifikasi</option>
            <option value="disetujui" @selected(request('status') === 'disetujui')>Disetujui</option>
            <option value="ditolak" @selected(request('status') === 'ditolak')>Ditolak</option>
            <option value="selesai" @selected(request('status') === 'selesai')>Selesai</option>
        </select>
        <button type="submit" class="btn-corp btn-corp-primary" style="padding:0.5rem 1rem; font-size:0.8rem;">
            <i class="fas fa-filter me-1"></i> Terapkan
        </button>
        @if (request()->anyFilled(['dari', 'sampai', 'status']))
            <a href="{{ route('karyawan.kunjungan-tamu') }}" class="btn-corp btn-corp-soft" style="padding:0.5rem 1rem; font-size:0.8rem;">
                <i class="fas fa-rotate-left"></i>
            </a>
        @endif
        <div class="kt-filter-divider"></div>
        <span class="kt-filter-count">{{ $tamus->total() }} tamu</span>
    </form>

    {{-- ============================================
         TABEL KUNJUNGAN (read-only)
         ============================================ --}}
    <div class="kt-table-wrap">
        <table class="kt-table">
            <thead>
                <tr>
                    <th class="col-nama">Nama Tamu</th>
                    <th class="col-instansi">Instansi</th>
                    <th class="col-jumlah text-center">Jumlah Tamu</th>
                    <th class="col-bidang">Jabatan</th>
                    <th class="col-status text-center">Status</th>
                    <th class="col-aksi text-center">Aksi / Log Verifikasi</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($tamus as $tamu)
                <tr>
                    <td class="col-nama">
                        <span class="kt-guest-name">{{ $tamu->nama }}</span>
                    </td>
                    <td>{{ $tamu->instansi ?? '—' }}</td>
                    <td class="text-center">{{ $tamu->jumlah_tamu }} orang</td>
                    <td>{{ $tamu->jabatan_ditemui ?? '—' }}</td>
                    <td class="text-center">
                        @if ($tamu->status_verifikasi === \App\Models\Tamu::STATUS_DITOLAK)
                            <span class="kt-badge ditolak" title="Kunjungan ditolak"><i class="fas fa-circle"></i> Ditolak</span>
                        @elseif ($tamu->status_verifikasi === \App\Models\Tamu::STATUS_DISETUJUI)
                            @if ($tamu->isSelesai())
                                <span class="kt-badge selesai"><i class="fas fa-circle"></i> Selesai</span>
                            @elseif ($tamu->checked_in_at)
                                <span class="kt-badge disetujui" title="Sedang berkunjung"><i class="fas fa-circle"></i> Berkunjung</span>
                            @else
                                <span class="kt-badge disetujui" title="Disetujui — tamu dapat berkunjung"><i class="fas fa-circle"></i> Disetujui</span>
                            @endif                            @else
                                <span class="kt-badge menunggu" title="Menunggu verifikasi"><i class="fas fa-circle"></i> Menunggu</span>
                            @endif
                    </td>
                    {{-- ======================================
                         AKSI / LOG VERIFIKASI — REVISI STATUS
                         Menunggu        → tombol Setujui & Batalkan
                         Disetujui       → tombol "Batalkan" (revisi)
                         Ditolak/Batal   → tombol "Setujui" (revisi)
                         + log siapa & kapan perubahan terakhir.
                         Status boleh diubah berulang (bukan sekali).
                         ====================================== --}}
                    <td class="kt-aksi text-center">
                        {{-- ======================================
                             AKSI STATUS — REVISI (bisa berulang):
                             Menunggu   -> Setujui & Batalkan
                             Disetujui  -> Batalkan (jadi Dibatalkan)
                             Dibatalkan -> Setujui (jadi Disetujui)
                             Log di bawahnya mencatat SIAPA & KAPAN
                             perubahan status terakhir.
                             ====================================== --}}
                        <div class="kt-aksi-btns">
                            <button type="button" class="kt-detail-btn" title="Detail Tamu"
                                    onclick="openDetailModal({{ $tamu->id }})">
                                <i class="fas fa-eye"></i>
                            </button>
                        @if ($tamu->status_verifikasi === \App\Models\Tamu::STATUS_MENUNGGU)
                                <form method="POST" action="{{ route('karyawan.kunjungan-tamu.verifikasi', $tamu) }}"
                                      data-swal-confirm="Setujui kunjungan {{ $tamu->nama }} pada {{ $tamu->tanggal_kunjungan?->translatedFormat('d F Y H:i') }}?"
                                      data-swal-confirm-title="Setujui Kunjungan?">
                                    @csrf
                                    <input type="hidden" name="keputusan" value="setuju">
                                    <button type="submit" class="kt-act-btn approve"
                                            title="Setujui kunjungan tamu {{ $tamu->nama }}">
                                        <i class="fas fa-check"></i> Setujui
                                    </button>
                                </form>
                                <form method="POST" action="{{ route('karyawan.kunjungan-tamu.verifikasi', $tamu) }}"
                                      data-swal-confirm="Batalkan kunjungan {{ $tamu->nama }} pada {{ $tamu->tanggal_kunjungan?->translatedFormat('d F Y H:i') }}?"
                                      data-swal-confirm-title="Batalkan Kunjungan?"
                                      data-swal-confirm-tone="danger">
                                    @csrf
                                    <input type="hidden" name="keputusan" value="tolak">
                                    <button type="submit" class="kt-act-btn cancel"
                                            title="Batalkan kunjungan tamu {{ $tamu->nama }}">
                                        <i class="fas fa-xmark"></i> Batalkan
                                    </button>
                                </form>
                        @elseif ($tamu->status_verifikasi === \App\Models\Tamu::STATUS_DISETUJUI)
                                {{-- Sudah Disetujui — aksi revisi menjadi Dibatalkan --}}
                                <form method="POST" action="{{ route('karyawan.kunjungan-tamu.verifikasi', $tamu) }}"
                                      data-swal-confirm="Ubah status kunjungan {{ $tamu->nama }} menjadi DIBATALKAN?"
                                      data-swal-confirm-title="Batalkan Kunjungan?"
                                      data-swal-confirm-tone="danger">
                                    @csrf
                                    <input type="hidden" name="keputusan" value="tolak">
                                    <button type="submit" class="kt-act-btn cancel"
                                            title="Ubah menjadi Dibatalkan">
                                        <i class="fas fa-rotate"></i> Batalkan
                                    </button>
                                </form>
                        @else
                                {{-- Dibatalkan — aksi revisi menjadi Disetujui --}}
                                <form method="POST" action="{{ route('karyawan.kunjungan-tamu.verifikasi', $tamu) }}"
                                      data-swal-confirm="Ubah status kunjungan {{ $tamu->nama }} menjadi DISETUJUI?"
                                      data-swal-confirm-title="Setujui Kunjungan?">
                                    @csrf
                                    <input type="hidden" name="keputusan" value="setuju">
                                    <button type="submit" class="kt-act-btn approve"
                                            title="Ubah menjadi Disetujui">
                                        <i class="fas fa-rotate"></i> Setujui
                                    </button>
                                </form>
                        @endif
                            </div>

                        @if ($tamu->status_verifikasi === \App\Models\Tamu::STATUS_MENUNGGU)
                            {{-- Belum ada perubahan status — tanpa log. --}}
                        @elseif ($tamu->status_verifikasi === \App\Models\Tamu::STATUS_DISETUJUI)
                            {{-- Disetujui — nama verifier mengikuti role verified_by:
                                 Admin (Super Admin / Admin Bidang) atau karyawan sendiri. --}}
                            <span class="kt-verify-log approved">
                                <i class="fas fa-circle-check"></i>
                                @if ($tamu->verified_at && $tamu->verifier)
                                    Sudah diizinkan oleh <strong>{{ $tamu->verifier_name }}</strong>
                                    pada tanggal {{ $tamu->verified_at->format('Y-m-d') }}
                                    jam {{ $tamu->verified_at->format('H.i') }}
                                @else
                                    Sudah diizinkan oleh <strong>{{ $tamu->verifier_name }}</strong>
                                @endif
                            </span>
                        @else
                            {{-- Ditolak / Dibatalkan — sertakan role verifier. --}}
                            <span class="kt-verify-log cancelled">
                                <i class="fas fa-circle-xmark"></i>
                                @if ($tamu->verified_at && $tamu->verifier)
                                    Dibatalkan oleh {{ $tamu->verifier_role_label }}
                                    atasnama <strong>{{ $tamu->verifier_name }}</strong>
                                    pada tanggal {{ $tamu->verified_at->format('Y-m-d') }}
                                    jam {{ $tamu->verified_at->format('H.i') }}
                                @else
                                    Dibatalkan oleh {{ $tamu->verifier_role_label }}
                                    atasnama <strong>{{ $tamu->verifier_name }}</strong>
                                @endif
                            </span>
                        @endif
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="6">
                        <div class="kt-empty">
                            <div class="empty-icon"><i class="fas fa-door-open"></i></div>
                            <h6>Belum ada kunjungan tamu untuk Anda</h6>
                            <p>Kunjungan akan tampil di sini setelah ada pendaftar memilih nama Anda pada kolom
                               "Orang yang Ditemui" di form registrasi tamu.</p>
                        </div>
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{-- ============================================
         PAGINATION (pola page-pagination karyawan.css)
         ============================================ --}}
    @if ($tamus->hasPages())
    <div class="page-pagination">
        <div class="pagination">
            @if ($tamus->onFirstPage())
                <span class="page-btn disabled"><i class="fas fa-chevron-left"></i></span>
            @else
                <a class="page-btn" href="{{ $tamus->previousPageUrl() }}"><i class="fas fa-chevron-left"></i></a>
            @endif

            @foreach ($tamus->getUrlRange(max(1, $tamus->currentPage() - 2), min($tamus->lastPage(), $tamus->currentPage() + 2)) as $page => $url)
                <a class="page-btn {{ $page == $tamus->currentPage() ? 'active' : '' }}" href="{{ $url }}">{{ $page }}</a>
            @endforeach

            @if ($tamus->hasMorePages())
                <a class="page-btn" href="{{ $tamus->nextPageUrl() }}"><i class="fas fa-chevron-right"></i></a>
            @else
                <span class="page-btn disabled"><i class="fas fa-chevron-right"></i></span>
            @endif
        </div>
    </div>
    @endif

    {{-- ============================================
         MODAL: DOKUMEN TAMU (link unduh privat)
         ============================================ --}}
    <div class="tamu-modal-overlay" id="dokumenModal" onclick="if(event.target===this) closeTamuModal('dokumenModal')">
        <div class="tamu-modal">
            <div class="tamu-modal-header">
                <h6><i class="fas fa-file-shield" style="color: var(--kry-teal);"></i> Dokumen Tamu — <span id="dokumenModalName"></span></h6>
                <button type="button" class="tamu-modal-close" onclick="closeTamuModal('dokumenModal')"><i class="fas fa-xmark"></i></button>
            </div>
            <div class="tamu-modal-body" style="text-align:center;">
                <p style="font-size:0.82rem; color:var(--kry-muted); margin:0 0 1rem;">
                    Dokumen pendukung tamu (arsip KTP, surat permohonan, dll.) tersimpan privat.
                    Berkas ZIP/RAR akan terunduh; PDF/gambar tampil di tab baru.
                </p>
                <a id="dokumenModalUrl" href="#" target="_blank" rel="noopener" class="btn-corp btn-corp-primary">
                    <i class="fas fa-download me-1"></i> Buka / Unduh Dokumen
                </a>
            </div>
        </div>
    </div>

    {{-- ============================================
         MODAL: DETAIL TAMU — parsial bersama (shell, diisi JS openDetailModal)
         ============================================ --}}
    @include('admin.tamu.detail-tamu-modal', [
        'tamu'        => null,
        'accentColor' => 'var(--kry-teal)',
    ])

@endsection

@push('scripts')
<script>
    /* ===== Buka/tutup modal generik (z-index bertingkat) ===== */
    function openTamuModal(id) {
        const el = document.getElementById(id);
        if (!el) {
            console.error('[Modal] Elemen tidak ditemukan:', id);
            return;
        }
        // Modal yang dibuka belakangan tampil di atas modal yang sudah terbuka
        // (mis. Dokumen Tamu di atas Detail Tamu).
        let topZ = 1055;
        document.querySelectorAll('.tamu-modal-overlay.show').forEach(function (openEl) {
            if (openEl === el) return;
            const z = parseInt(window.getComputedStyle(openEl).zIndex, 10) || 0;
            if (z >= topZ) topZ = z + 10;
        });
        el.style.zIndex = String(topZ);
        el.classList.add('show');
        document.body.style.overflow = 'hidden';
    }
    function closeTamuModal(id) {
        const el = document.getElementById(id);
        if (!el) return;
        el.classList.remove('show');
        el.style.zIndex = '';
        if (!document.querySelector('.tamu-modal-overlay.show')) {
            document.body.style.overflow = '';
        }
    }
    document.addEventListener('keydown', function (e) {
        if (e.key !== 'Escape') return;
        const terbuka = Array.prototype.slice.call(document.querySelectorAll('.tamu-modal-overlay.show'));
        if (!terbuka.length) return;
        terbuka.sort(function (a, b) {
            const za = parseInt(window.getComputedStyle(a).zIndex, 10) || 1055;
            const zb = parseInt(window.getComputedStyle(b).zIndex, 10) || 1055;
            return zb - za;
        });
        closeTamuModal(terbuka[0].id);
    });

    /* ===== Modal Dokumen ===== */
    function openDokumenModal(url, nama) {
        const urlEl = document.getElementById('dokumenModalUrl');
        const nameEl = document.getElementById('dokumenModalName');
        if (!urlEl || !nameEl) return;
        urlEl.href = url;
        nameEl.textContent = nama;
        openTamuModal('dokumenModal');
    }

    /* ===== Modal Detail ===== */
    var tamuData = @json($tamuData);

    function escHtml(s) {
        return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;')
                        .replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }
    function escAttr(s) { return escHtml(s).replace(/'/g, '&#39;'); }

    /* 08xx… / 8xx… / 62xx… → https://wa.me/62xx… (sama dgn Tamu::wa_number) */
    function waHref(no) {
        var d = String(no).replace(/\D/g, '');
        if (d.charAt(0) === '0') d = '62' + d.substring(1);
        else if (d.charAt(0) === '8') d = '62' + d;
        return 'https://wa.me/' + d;
    }

    function openDetailModal(id) {
        var t = tamuData[id];
        if (!t) return;

        var noHp = t.no_hp || t.wa || '';
        var waHtml = noHp
            ? '<a href="' + escAttr(waHref(t.wa || noHp)) + '" target="_blank" rel="noopener" class="wa-chat-link" title="Chat WhatsApp ke ' + escAttr(noHp) + ' (terbuka di tab baru)"><i class="fab fa-whatsapp"></i> ' + escHtml(noHp) + '</a>'
            : null;
        var emailHtml = t.email
            ? '<a href="mailto:' + escAttr(t.email) + '" class="mailto-link" title="' + escAttr(t.email) + ' — kirim email"><i class="fas fa-envelope"></i> ' + escHtml(t.email) + '</a>'
            : null;

        var rows = [
            ['Nama Lengkap', t.nama || '-'],
            ['NIK / No. KTP', t.nik || '-'],
            waHtml    ? ['No. WhatsApp / HP', waHtml, true] : null,
            emailHtml ? ['Email', emailHtml, true] : null,
            ['Instansi', t.instansi || '-'],
            ['Bidang Ditemui', t.tujuan || '-'],
            t.jabatan ? ['Jabatan Ditemui', t.jabatan] : null,
            t.orang   ? ['Orang yang Ditemui', t.orang] : null,
            ['Jumlah Tamu', (t.jumlah || 1) + ' orang'],
            ['Tanggal Kunjungan', t.tanggal || '-'],
            ['Waktu Pendaftaran', t.daftar || '-'],
        ];

        var body = document.getElementById('detailModalBody');
        if (!body) return;

        var info = body.querySelector('[data-role="info"]');
        if (info) {
            var infoHtml = '';
            rows.forEach(function (row) {
                if (!row) return;
                var value = row[2] ? String(row[1]) : escHtml(String(row[1]));
                infoHtml += '<div class="detail-row"><dt>' + escHtml(row[0]) + '</dt><dd>' + value + '</dd></div>';
            });
            info.innerHTML = infoHtml;
        }

        renderStatusCard(t);

        var keperluanWrap = body.querySelector('[data-role="keperluan-wrap"]');
        if (keperluanWrap) {
            keperluanWrap.hidden = !t.keperluan;
            if (t.keperluan) {
                body.querySelector('[data-role="keperluan"]').innerHTML =
                    escHtml(String(t.keperluan)).replace(/\n/g, '<br>');
            }
        }

        var dokumenWrap = body.querySelector('[data-role="dokumen-wrap"]');
        if (dokumenWrap) {
            dokumenWrap.hidden = !t.dokumen;
            if (t.dokumen) {
                var docWrap = body.querySelector('[data-role="dokumen"]');
                docWrap.textContent = '';
                var docLink = document.createElement('a');
                docLink.href = '#';
                docLink.dataset.dokumenUrl = String(t.dokumen || '');
                docLink.dataset.dokumenNama = String(t.nama || '-');
                docLink.className = 'dtm-doc-btn';
                docLink.title = 'Buka / unduh dokumen (tab baru)';
                docLink.addEventListener('click', function (event) {
                    event.preventDefault();
                    openDokumenModal(this.dataset.dokumenUrl, this.dataset.dokumenNama);
                });
                var docIcon = document.createElement('i');
                docIcon.className = 'fas fa-paperclip';
                docLink.append(docIcon, document.createTextNode(' Buka / Unduh Dokumen'));
                docWrap.appendChild(docLink);
            }
        }

        openTamuModal('detailModal');
    }

    function renderStatusCard(t) {
        var card = document.querySelector('#detailModalBody [data-role="status-card"]');
        if (!card || !t) return;

        var labelMap = { menunggu: 'Menunggu', disetujui: 'Disetujui', ditolak: 'Ditolak', selesai: 'Selesai' };
        var status = labelMap[t.verifikasi] ? t.verifikasi : 'menunggu';

        var badge = card.querySelector('[data-role="status-badge"]');
        if (badge) { badge.className = 'dtm-status-chip ' + status; }

        var label = card.querySelector('[data-role="status-label"]');
        if (label) { label.textContent = labelMap[status]; }

        var info = card.querySelector('[data-role="status-info"]');
        if (info) {
            info.textContent = t.log || 'Belum ada perubahan status — kunjungan menunggu verifikasi.';
        }

        card.hidden = false;
    }
</script>
@endpush
