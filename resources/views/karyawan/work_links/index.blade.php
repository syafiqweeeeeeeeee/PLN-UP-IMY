@extends('layouts.karyawan')

@push('vendor_styles')
    <link rel="stylesheet" data-page href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" data-page href="{{ asset('css/admin.css') }}?v={{ @filemtime(public_path('css/admin.css')) }}">
@endpush
@push('vendor_scripts')
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js"></script>
@endpush

@section('title', 'Manajemen Link Kerja — Portal PLTU Indramayu')
@section('page-title', 'Link Kerja')

@push('styles')
<style>
    /* ============================================
       WORK LINKS — pola halaman Pengumuman (tabel)
       ============================================ */
    .worklink-badge {
        font-size: 0.68rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        padding: 0.25rem 0.65rem;
        border-radius: 20px;
        white-space: nowrap;
    }
    .worklink-badge.umum {
        background: #dcfce7;
        color: #166534;
    }
    .worklink-badge.khusus {
        background: rgba(0, 143, 168, 0.14);
        color: #007790;
    }
    .worklink-status-badge {
        font-size: 0.68rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        padding: 0.25rem 0.65rem;
        border-radius: 20px;
        white-space: nowrap;
    }
    .worklink-status-badge.aktif {
        background: #dcfce7;
        color: #166534;
    }
    .worklink-status-badge.nonaktif {
        background: #fee2e2;
        color: #b91c1c;
    }
    .worklink-icon {
        width: 36px;
        height: 36px;
        border-radius: 10px;
        background: linear-gradient(135deg, #008fa8, #00566b);
        color: #fff;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 0.9rem;
        flex-shrink: 0;
    }
    .worklink-url {
        color: var(--ink-faint);
        font-size: 0.78rem;
        font-family: monospace;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
        max-width: 280px;
    }
    .target-cell {
        font-size: 0.8rem;
        color: var(--ink-muted);
        white-space: nowrap;
    }

    /* ============================================
       DELETE CONFIRMATION MODAL (pola news modal)
       ============================================ */
    .worklink-delete-overlay {
        display: none;
        position: fixed;
        inset: 0;
        background: rgba(0, 0, 0, 0.5);
        z-index: 2000;
        align-items: center;
        justify-content: center;
        padding: 1rem;
        backdrop-filter: blur(4px);
    }
    .worklink-delete-overlay.show { display: flex; }
    .worklink-delete-dialog {
        background: #fff;
        border-radius: 16px;
        padding: 2rem 1.75rem 1.5rem;
        max-width: 420px;
        width: 100%;
        text-align: center;
        box-shadow: 0 20px 60px rgba(0, 0, 0, 0.25);
        animation: worklinkDeleteIn 0.25s cubic-bezier(0.4, 0, 0.2, 1);
    }
    @keyframes worklinkDeleteIn {
        from { opacity: 0; transform: scale(0.9) translateY(10px); }
        to   { opacity: 1; transform: scale(1) translateY(0); }
    }
    .worklink-delete-icon {
        width: 56px;
        height: 56px;
        margin: 0 auto 1rem;
        background: #FEE2E2;
        color: #DC2626;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.4rem;
    }
    .worklink-delete-title { font-size: 1.05rem; font-weight: 700; color: #1f2937; margin: 0 0 0.5rem; }
    .worklink-delete-text { font-size: 0.88rem; color: #6b7280; line-height: 1.6; margin: 0 0 0.35rem; }
    .worklink-delete-name {
        font-size: 0.85rem;
        font-weight: 600;
        color: #1f2937;
        background: #f9fafb;
        border: 1px solid #e5e7eb;
        border-radius: 8px;
        padding: 0.5rem 0.75rem;
        margin: 0.75rem 0 1.25rem;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }
    .worklink-delete-actions { display: flex; gap: 0.6rem; justify-content: center; }
    .worklink-delete-btn {
        padding: 0.6rem 1.5rem;
        border-radius: 10px;
        font-weight: 600;
        font-size: 0.85rem;
        cursor: pointer;
        transition: all 0.2s ease;
        border: none;
    }
    .worklink-delete-btn.cancel { background: #f3f4f6; color: #6b7280; }
    .worklink-delete-btn.cancel:hover { background: #e5e7eb; color: #374151; }
    .worklink-delete-btn.confirm { background: #DC2626; color: #fff; }
    .worklink-delete-btn.confirm:hover {
        background: #B91C1C;
        transform: translateY(-1px);
        box-shadow: 0 4px 12px rgba(220, 38, 38, 0.3);
    }

    /* ============================================
       EDIT MODAL (pop-up update tanpa pindah halaman)
       ============================================ */
    .worklink-edit-overlay {
        display: none;
        position: fixed;
        inset: 0;
        background: rgba(0, 0, 0, 0.5);
        z-index: 2000;
        align-items: center;
        justify-content: center;
        padding: 1rem;
        backdrop-filter: blur(4px);
    }
    .worklink-edit-overlay.show { display: flex; }
    .worklink-edit-dialog {
        background: #fff;
        border-radius: 16px;
        width: 100%;
        max-width: 640px;
        max-height: 92vh;
        max-height: 92dvh;   /* viewport dinamis (mobile browser) */
        display: flex;
        flex-direction: column;
        min-height: 0;
        overflow: hidden;    /* rounded corner memotong body scroll */
        box-shadow: 0 20px 60px rgba(0, 0, 0, 0.25);
        animation: worklinkEditIn 0.25s cubic-bezier(0.4, 0, 0.2, 1);
    }
    @keyframes worklinkEditIn {
        from { opacity: 0; transform: scale(0.95) translateY(10px); }
        to   { opacity: 1; transform: scale(1) translateY(0); }
    }
    /* Rantai flex dialog → form → body: tanpa ini body tumbuh melebihi
       dialog (min-height:auto) dan FOOTER TERDORONG keluar layar —
       penyebab tombol Batal/Simpan terpotong. */
    .worklink-edit-dialog > form {
        display: flex;
        flex-direction: column;
        flex: 1 1 auto;
        min-height: 0;
    }
    .worklink-edit-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 1rem;
        padding: 1.15rem 1.5rem;
        border-bottom: 1px solid #e5e7eb;
        flex: 0 0 auto;
    }
    .worklink-edit-title {
        font-size: 1rem;
        font-weight: 700;
        color: #1f2937;
        margin: 0;
        display: flex;
        align-items: center;
        gap: 0.55rem;
    }
    .worklink-edit-title i { color: var(--pln-blue, #005b9c); }
    .worklink-edit-close {
        width: 32px;
        height: 32px;
        border: none;
        border-radius: 8px;
        background: #f3f4f6;
        color: #6b7280;
        cursor: pointer;   /* affordance: tombol interaktif */
        pointer-events: auto;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        transition: all 0.2s ease;
        flex-shrink: 0;
    }
    .worklink-edit-close:hover { background: #e5e7eb; color: #374151; }
    .worklink-edit-body {
        padding: 1.25rem 1.5rem;
        flex: 1 1 auto;
        min-height: 0;        /* kunci scroll di dalam flex column */
        overflow-y: auto;
        overscroll-behavior: contain;
    }
    .worklink-edit-footer {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 0.75rem;
        padding: 1rem 1.5rem;
        border-top: 1px solid #e5e7eb;
        flex: 0 0 auto;       /* footer selalu terlihat utuh */
        flex-wrap: wrap;
    }
    .worklink-edit-info {
        font-size: 0.72rem;
        color: #9ca3af;
        display: flex;
        align-items: center;
        gap: 0.35rem;
    }
    .worklink-edit-actions { display: flex; gap: 0.6rem; }
    .worklink-edit-btn {
        padding: 0.6rem 1.4rem;
        border-radius: 10px;
        font-weight: 600;
        font-size: 0.85rem;
        cursor: pointer;   /* affordance: tombol interaktif */
        pointer-events: auto;
        transition: all 0.2s ease;
        border: none;
        display: inline-flex;
        align-items: center;
        gap: 0.4rem;
    }
    .worklink-edit-btn.cancel { background: #f3f4f6; color: #6b7280; }
    .worklink-edit-btn.cancel:hover { background: #e5e7eb; color: #374151; }
    .worklink-edit-btn.save { background: var(--pln-blue, #005b9c); color: #fff; }
    .worklink-edit-btn.save:hover { background: #004a7c; transform: translateY(-1px); box-shadow: 0 4px 12px rgba(0, 91, 156, 0.3); }
    .worklink-edit-btn.save:disabled { opacity: 0.65; cursor: not-allowed; transform: none; box-shadow: none; }

    /* Layar kecil: footer actions pindah baris, tombol full-width —
       tidak ada tombol terpotong. */
    @media (max-width: 576px) {
        .worklink-edit-overlay { padding: 0.5rem; }
        .worklink-edit-dialog { max-height: 96dvh; border-radius: 14px; }
        .worklink-edit-head { padding: 0.9rem 1rem; }
        .worklink-edit-body { padding: 1rem; }
        .worklink-edit-footer { padding: 0.75rem 1rem; }
        .worklink-edit-info { display: none; }
        .worklink-edit-actions { width: 100%; }
        .worklink-edit-actions .worklink-edit-btn { flex: 1; justify-content: center; }
    }

    /* Preview ikon (pola icon-preview form) */
    .wl-icon-wrap { display: flex; align-items: center; gap: 0.5rem; }
    .wl-icon-preview {
        width: 40px;
        height: 40px;
        border-radius: 10px;
        background: linear-gradient(135deg, #008fa8, #00566b);
        color: #fff;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 1rem;
        flex-shrink: 0;
    }

    html.theme-dark .worklink-edit-dialog { background: var(--panel, #1f2937); }
    html.theme-dark .worklink-edit-head,
    html.theme-dark .worklink-edit-footer { border-color: var(--line, #374151); }
    html.theme-dark .worklink-edit-title { color: var(--ink-heading, #f9fafb); }
    html.theme-dark .worklink-edit-close { background: var(--panel-2, #111827); color: var(--ink-muted, #9ca3af); }
    html.theme-dark .worklink-edit-info { color: var(--ink-faint, #6b7280); }

    /* Target khusus dalam modal (pola #targetKhususPanel form) */
    .worklink-target-panel {
        border: 1px dashed #cbd5e1;
        border-radius: 12px;
        padding: 1rem 1.25rem;
        background: #f9fafb;
    }
    html.theme-dark .worklink-target-panel { border-color: var(--line, #374151); background: var(--panel, #111827); }
    .worklink-target-panel.hidden-panel { display: none; }

    /* Kategori pill di dalam modal (pola category-pill form) */
    .wl-modal-pills { display: flex; gap: 0.5rem; flex-wrap: wrap; }
    .wl-modal-pill { position: relative; }
    .wl-modal-pill input { display: none; }
    .wl-modal-pill-label {
        display: inline-flex;
        align-items: center;
        gap: 0.4rem;
        padding: 0.45rem 0.95rem;
        border-radius: 10px;
        border: 1.5px solid #e5e7eb;
        background: #fff;
        font-size: 0.8rem;
        font-weight: 600;
        cursor: pointer;
        transition: all 0.2s ease;
        color: #6b7280;
    }
    html.theme-dark .wl-modal-pill-label { background: var(--panel, #1f2937); border-color: var(--line, #374151); color: var(--ink-muted, #9ca3af); }
    .wl-modal-pill-label:hover {
        border-color: #94a3b8;
        background: #f9fafb;
        transform: translateY(-1px);
    }
    html.theme-dark .wl-modal-pill-label:hover { border-color: var(--ink-faint, #6b7280); background: var(--panel-hover, #111827); }
    .wl-modal-pill input:checked + .wl-modal-pill-label {
        color: #fff;
        border-color: transparent;
        box-shadow: 0 2px 8px rgba(0,0,0,0.12);
    }
    .wl-modal-pill input:checked + .wl-modal-pill-label.cat-umum   { background: #16a34a; }
    .wl-modal-pill input:checked + .wl-modal-pill-label.cat-khusus { background: var(--pln-blue, #005b9c); }

    /* Status radio di dalam modal (pola status-radio form) */
    .wl-modal-status span {
        display: inline-flex;
        align-items: center;
        gap: 0.45rem;
        padding: 0.5rem 0.95rem;
        border-radius: 10px;
        border: 1.5px solid #e5e7eb;
        background: #fff;
        font-size: 0.8rem;
        font-weight: 600;
        color: #6b7280;
        cursor: pointer;
        transition: all 0.2s ease;
    }
    html.theme-dark .wl-modal-status span { background: var(--panel, #1f2937); border-color: var(--line, #374151); color: var(--ink-muted, #9ca3af); }
    /* Radio disembunyikan visual (tetap ada di DOM → terkirim saat
       disubmit); klik label tetap men-toggle nilai radio. */
    .wl-modal-status { position: relative; }
    .wl-modal-status input {
        position: absolute;
        opacity: 0;
        width: 1px;
        height: 1px;
        margin: 0;
        pointer-events: none;
    }
    .wl-modal-status:hover span { border-color: #94a3b8; transform: translateY(-1px); }
    .wl-modal-status:has(input:checked) span {
        border-color: var(--pln-blue, #005b9c);
        background: #f0f7ff;
        color: var(--pln-blue, #005b9c);
    }
    .wl-modal-status:has(input:focus-visible) span {
        outline: 2px solid var(--pln-blue, #005b9c);
        outline-offset: 2px;
    }
</style>
@endpush

@section('content')
{{-- Flash sukses (tambah / ubah / hapus / status link) → pop-up
     SweetAlert tengah layar (AdminSwal di layout). --}}
@if (session('success'))
    <div hidden data-swal-success="{{ session('success') }}"></div>
@endif
@if (session('error'))
    <div hidden data-swal-error="{{ session('error') }}"></div>
@endif
{{-- ============================================
     PAGE HEADER (pola /admin/announcements)
     ============================================ --}}
<div class="page-header-card">
    <div class="header-row">
        <div class="header-left">
            <h5><i class="fas fa-link header-icon"></i>Manajemen Link Kerja</h5>
            <p>Kelola tautan alat kerja Portal Karyawan.</p>
        </div>
        @can('work_links.create')
        <a href="{{ route('karyawan.work-links.create') }}" class="btn-corp btn-corp-add">
            <i class="fas fa-plus"></i> Tambah Link Kerja
        </a>
        @endcan
    </div>

    <div class="stat-chips-row">
        <div class="stat-chip">
            <span class="stat-dot blue"></span>
            Total
            <span class="stat-number">{{ $links->total() }}</span>
        </div>
        <div class="stat-chip">
            <span class="stat-dot green"></span>
            Aktif
            <span class="stat-number">{{ \App\Models\WorkLink::where('is_active', true)->count() }}</span>
        </div>
        <div class="stat-chip">
            <span class="stat-dot amber"></span>
            Nonaktif
            <span class="stat-number">{{ \App\Models\WorkLink::where('is_active', false)->count() }}</span>
        </div>
    </div>
</div>

{{-- ============================================
     FILTER BAR
     ============================================ --}}
<div class="page-filter-bar">
    <div class="search-wrapper">
        <i class="fas fa-search search-icon"></i>
        <input type="text" id="searchInput" class="filter-input" placeholder="Cari nama link atau URL..." value="{{ request('q') }}">
    </div>
    <div class="filter-divider"></div>
    <select id="filterCategory" class="filter-input" style="width:auto;">
        <option value="">Semua Kategori</option>
        <option value="umum" {{ request('kategori') === 'umum' ? 'selected' : '' }}>All</option>
        <option value="khusus" {{ request('kategori') === 'khusus' ? 'selected' : '' }}>Khusus</option>
    </select>
    <select id="filterStatus" class="filter-input" style="width:auto;">
        <option value="">Semua Status</option>
        <option value="aktif" {{ request('status') === 'aktif' ? 'selected' : '' }}>Aktif</option>
        <option value="nonaktif" {{ request('status') === 'nonaktif' ? 'selected' : '' }}>Nonaktif</option>
    </select>
    <div class="filter-divider"></div>
    <span class="filter-count">{{ $links->total() }} link kerja</span>
</div>

{{-- ============================================
     WORK LINK TABLE
     ============================================ --}}
<div class="dash-card">
    <div class="table-responsive">
        <table class="table admin-table align-middle mb-0">
            <thead>
                <tr>
                    <th>Nama Link</th>
                    <th class="col-hide-mobile">URL</th>
                    <th>Kategori</th>
                    <th>Bidang</th>
                    <th>Tingkat</th>
                    <th>Status</th>
                    <th class="th-actions">Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($links as $item)
                @php
                    // Kategori 'umum' tampil sebagai "ALL" di seluruh UI —
                    // nilai DB tetap 'umum' (lihat WorkLink::CATEGORY_UMUM).
                    $wlOwnerLabel = $item->category === \App\Models\WorkLink::CATEGORY_UMUM
                        ? 'ALL'
                        : (\App\Models\User::DEPARTMENTS[$item->department] ?? $item->department);

                    /* HAK AKSES KELOLA (tulis):
                       - Super Admin        → semua link.
                       - Admin Bidang       → link 'umum' + 'khusus' milik
                         bidangnya; link khusus bidang lain diblokir.
                       Read selalu bebas (seluruh katalog terlihat). */
                    $wlCanEdit = auth()->check() && (
                        auth()->user()->isSuperAdmin()
                        || $item->category === \App\Models\WorkLink::CATEGORY_UMUM
                        || ($item->category === \App\Models\WorkLink::CATEGORY_KHUSUS
                            && $item->department === auth()->user()->boundDepartment())
                    );
                @endphp
                <tr data-id="{{ $item->id }}"
                    data-title="{{ strtolower($item->title) }}"
                    data-url="{{ strtolower($item->url) }}"
                    data-category="{{ $item->category }}"
                    data-status="{{ $item->is_active ? 'aktif' : 'nonaktif' }}"
                    data-can-edit="{{ $wlCanEdit ? 'true' : 'false' }}"
                    data-owner-label="{{ $wlOwnerLabel }}"
                    data-user-department-label="{{ auth()->check() ? (\App\Models\User::DEPARTMENTS[auth()->user()->boundDepartment()] ?? '') : '' }}"
                    {{-- json_encode TANPA e() manual: {{ }} sudah meng-escape
                         sekali (" → &quot;) — e() ganda membuat atribut
                         tak ter-parse (JSON.parse gagal) sehingga data link
                         tidak pernah ter-populate di modal edit. --}}
                    data-link="{{ json_encode($item->only(['id', 'title', 'url', 'description', 'icon', 'category', 'bidang_id', 'jabatan_id', 'department', 'sub_department', 'is_active'])) }}">
                    <td>
                        <div class="d-flex align-items-center gap-2">
                            <span class="worklink-icon"><i class="{{ $item->icon_class }}"></i></span>
                            <div style="min-width: 0;">
                                <div class="worklink-name" style="font-weight: 600; color: var(--ink-heading); font-size: 0.88rem;">
                                    {{ $item->title }}
                                </div>
                                @if ($item->description)
                                    <div class="worklink-desc" style="color: var(--ink-faint); font-size: 0.76rem; max-width: 260px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">
                                        {{ $item->description }}
                                    </div>
                                @endif
                            </div>
                        </div>
                    </td>
                    <td class="col-hide-mobile">
                        <a href="{{ $item->url }}" target="_blank" rel="noopener" class="worklink-url" title="{{ $item->url }}">
                            {{ $item->url }}
                        </a>
                    </td>
                    <td>
                        {{-- Label kategori: 'umum' → ALL, 'khusus' → Khusus.
                             Class CSS tetap mengikuti nilai DB (umum = hijau). --}}
                        <span class="worklink-badge {{ $item->category }}">{{ $item->category === \App\Models\WorkLink::CATEGORY_UMUM ? 'All' : 'Khusus' }}</span>
                    </td>
                    <td>
                        <span class="target-cell">
                            {{ $item->category === 'umum' ? '—' : ($item->department_label ?? '-') }}
                        </span>
                    </td>
                    <td>
                        <span class="target-cell">
                            @if ($item->category === 'umum')
                                —
                            @elseif ($item->jabatan)
                                Sub: {{ \App\Models\Jabatan::subBidangLabel($item->jabatan->nama) }}
                            @elseif ($item->sub_department)
                                {{ \App\Models\User::subDepartmentLabel($item->department, $item->sub_department) ?? $item->sub_department }}
                            @else
                                Seluruh bidang
                            @endif
                        </span>
                    </td>
                    <td>
                        <span class="worklink-status-badge {{ $item->is_active ? 'aktif' : 'nonaktif' }}">
                            {{ $item->is_active ? 'Aktif' : 'Nonaktif' }}
                        </span>
                    </td>
                    <td class="td-actions">
                        <div class="d-flex gap-1 justify-content-end">
                            @can('work_links.edit')
                            {{-- Edit via pop-up modal (tanpa pindah halaman).
                                 Klik diblokir via JS bila link bukan milik
                                 bidang admin yang login (SweetAlert). --}}
                            <button type="button" class="news-action-btn edit" title="Edit"
                                    onclick="openWorkLinkEditModal(this)">
                                <i class="fas fa-pen"></i>
                            </button>
                            <form action="{{ route('karyawan.work-links.toggle-status', $item) }}" method="POST" style="display:inline;">
                                @csrf
                                @method('PATCH')
                                <button type="submit" class="news-action-btn {{ $item->is_active ? 'unpublish' : 'publish' }}"
                                        title="{{ $item->is_active ? 'Nonaktifkan' : 'Aktifkan' }}">
                                    <i class="fas {{ $item->is_active ? 'fa-eye-slash' : 'fa-eye' }}"></i>
                                </button>
                            </form>
                            @endcan
                            @can('work_links.delete')
                            {{-- Blokir via JS bila link bukan milik bidang admin
                                 yang login (SweetAlert toast) — pola tombol edit. --}}
                            <button type="button" class="news-action-btn delete" title="Hapus"
                                    onclick="openWorkLinkDeleteModal(this, '{{ route('karyawan.work-links.destroy', $item) }}', '{{ addslashes($item->title) }}')">
                                <i class="fas fa-trash"></i>
                            </button>
                            @endcan
                        </div>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="7">
                        <div class="news-empty-state" style="grid-column: auto; border: none;">
                            <div class="empty-icon"><i class="fas fa-link"></i></div>
                            <h6>Belum ada link kerja</h6>
                            <p>Klik tombol "Tambah Link Kerja" untuk membuat tautan baru untuk Portal Karyawan.</p>
                            @can('work_links.create')
                            <a href="{{ route('karyawan.work-links.create') }}" class="btn-corp btn-corp-add">
                                <i class="fas fa-plus"></i> Tambah Link Pertama
                            </a>
                            @endcan
                        </div>
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($links->hasPages())
    <div class="page-pagination">
        <div class="pagination">
            @if ($links->onFirstPage())
                <span class="page-btn disabled"><i class="fas fa-chevron-left"></i></span>
            @else
                <a class="page-btn" href="{{ $links->previousPageUrl() }}"><i class="fas fa-chevron-left"></i></a>
            @endif

            @foreach ($links->getUrlRange(max(1, $links->currentPage() - 2), min($links->lastPage(), $links->currentPage() + 2)) as $page => $url)
                <a class="page-btn {{ $page == $links->currentPage() ? 'active' : '' }}" href="{{ $url }}">{{ $page }}</a>
            @endforeach

            @if ($links->hasMorePages())
                <a class="page-btn" href="{{ $links->nextPageUrl() }}"><i class="fas fa-chevron-right"></i></a>
            @else
                <span class="page-btn disabled"><i class="fas fa-chevron-right"></i></span>
            @endif
        </div>
    </div>
    @endif
</div>

{{-- ============================================
     DELETE CONFIRMATION MODAL
     ============================================ --}}
<div class="worklink-delete-overlay" id="deleteWorkLinkModal">
    <div class="worklink-delete-dialog">
        <div class="worklink-delete-icon">
            <i class="fas fa-trash-can"></i>
        </div>
        <h6 class="worklink-delete-title">Hapus Link Kerja?</h6>
        <p class="worklink-delete-text">Apakah Anda yakin ingin menghapus link kerja ini?</p>
        <div class="worklink-delete-name" id="deleteWorkLinkTitle"></div>
        <div class="worklink-delete-actions">
            <button class="worklink-delete-btn cancel" onclick="closeWorkLinkDeleteModal()">Batal</button>
            <form id="deleteWorkLinkForm" method="POST" style="display:inline;">
                @csrf
                @method('DELETE')
                <button type="submit" class="worklink-delete-btn confirm">
                    <i class="fas fa-trash me-1"></i> Ya, Hapus
                </button>
            </form>
        </div>
    </div>
</div>

{{-- ============================================
     EDIT MODAL — pop-up update tanpa pindah halaman.
     Diisi via JS dari data-link pada baris tabel;
     submit AJAX → update baris tanpa reload.
     ============================================ --}}
@php
    /* Konteks modal edit — $bidangOptions / $lockedBidangId /
       $lockedBidangLabel disiapkan WorkLinkController::index() dari
       MASTER BIDANG (tabel bidangs), sumber yang sama dengan form. */

    /* Daftar 8 ikon utama FontAwesome (library ikon yang dipakai layout
       admin). Nilai 'value' = nama class yang disimpan ke DB;
       label = kategori fungsional link kerja. */
    $wlIconOptions = [
        'fa-solid fa-link'       => 'Umum / Link',
        'fa-solid fa-gauge-high' => 'Dashboard / Monitoring',
        'fa-solid fa-file-lines' => 'Dokumen & SPO',
        'fa-solid fa-envelope'   => 'Email & Webmail',
        'fa-solid fa-id-card'    => 'Kepegawaian & SDM',
        'fa-solid fa-wrench'     => 'Pemeliharaan & Teknik',
        'fa-solid fa-hard-hat'   => 'K3 & Safety',
        'fa-solid fa-database'   => 'Sistem & Database',
    ];
@endphp

<div class="worklink-edit-overlay" id="workLinkEditModal" aria-hidden="true">
    <div class="worklink-edit-dialog" role="dialog" aria-modal="true" aria-labelledby="workLinkEditTitleBar">
        <div class="worklink-edit-head">
            <h6 class="worklink-edit-title" id="workLinkEditTitleBar">
                <i class="fas fa-pen-to-square"></i> Edit Link Kerja
            </h6>
            <button type="button" class="worklink-edit-close" onclick="closeWorkLinkEditModal()" aria-label="Tutup">
                <i class="fas fa-xmark"></i>
            </button>
        </div>

        <form id="workLinkEditForm" method="POST" action="" novalidate>
            @csrf
            @method('PUT')

            <div class="worklink-edit-body">
                <div class="form-group">
                    <label class="form-group-label" for="wlEditTitle">
                        Title / Nama Link <span class="required">*</span>
                    </label>
                    <input type="text" id="wlEditTitle" name="title" class="form-input"
                           placeholder="Contoh: Dashboard Kontrol Pembangkit" maxlength="255">
                </div>

                <div class="row g-2">
                    <div class="col-lg-7">
                        <div class="form-group">
                            <label class="form-group-label" for="wlEditUrl">
                                URL Tujuan <span class="required">*</span>
                            </label>
                            <input type="text" id="wlEditUrl" name="url" class="form-input"
                                   placeholder="https://contoh.pln-np.co.id" maxlength="500">
                        </div>
                    </div>
                    <div class="col-lg-5">
                        <div class="form-group">
                            <label class="form-group-label" for="wlEditIcon">Select Icon</label>
                            <div class="wl-icon-wrap">
                                <span class="wl-icon-preview" id="wlEditIconPreview">
                                    <i class="fa-solid fa-link" id="wlEditIconPreviewEl"></i>
                                </span>
                                <select id="wlEditIcon" name="icon" class="form-input" style="flex:1;">
                                    @foreach ($wlIconOptions as $wlIconValue => $wlIconLabel)
                                        <option value="{{ $wlIconValue }}">{{ $wlIconLabel }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="form-hint flex">
                                <i class="far fa-lightbulb"></i> Ikon FontAwesome yang tampil di kartu link Portal Karyawan
                            </div>
                        </div>
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-group-label" for="wlEditDescription">
                        Deskripsi Singkat <span class="optional">(opsional)</span>
                    </label>
                    <textarea id="wlEditDescription" name="description" class="form-input"
                              rows="2" maxlength="1000"
                              placeholder="Jelaskan fungsi singkat link ini..."></textarea>
                </div>

                <div class="form-group">
                    <label class="form-group-label">Kategori <span class="required">*</span></label>
                    <div class="wl-modal-pills">
                        <div class="wl-modal-pill">
                            <input type="radio" name="category" value="umum" id="wlEditCatUmum" checked>
                            <label for="wlEditCatUmum" class="wl-modal-pill-label cat-umum">
                                <i class="fas fa-users"></i> All
                            </label>
                        </div>
                        <div class="wl-modal-pill">
                            <input type="radio" name="category" value="khusus" id="wlEditCatKhusus">
                            <label for="wlEditCatKhusus" class="wl-modal-pill-label cat-khusus">
                                <i class="fas fa-user-lock"></i> Khusus
                            </label>
                        </div>
                    </div>
                </div>

                {{-- Panel target khusus — tampil hanya saat kategori Khusus.
                     Bidang dari MASTER BIDANG + Sub-Bidang dari MASTER
                     JABATAN yang berelasi dengan Bidang terpilih (label
                     tanpa prefix gelar). Sub-Bidang opsional: kosong =
                     seluruh pegawai Bidang; dipilih = jabatan itu +
                     seluruh bawahannya. Akun terkunci sub-bidang: read-only. --}}
                <div class="worklink-target-panel hidden-panel" id="wlEditTargetPanel">
                    <div class="row g-2">
                        <div class="col-md-5">
                            <div class="form-group">
                                {{-- Floating label DI DALAM box — label utama
                                     disembunyikan visual (screen reader tetap baca). --}}
                                <label class="form-group-label pln-label-sr" for="wlEditBidang">
                                    Bidang <span class="required">*</span>
                                    @if ($lockedBidangId)
                                        <span class="optional"><i class="fas fa-lock" style="font-size:0.7rem;"></i> terkunci ({{ $lockedBidangLabel }})</span>
                                    @endif
                                </label>
                                <div class="pln-select-wrap is-required">
                                    <span class="pln-field-float">Bidang <span class="required">*</span></span>
                                    <select id="wlEditBidang" name="bidang_id" class="form-input"
                                            @if ($lockedBidangId) disabled @endif>
                                        {{-- Opsi value kosong tetap ada secara native
                                             (pengiriman nilai kosong & validasi) namun
                                             TIDAK ditampilkan di panel custom. --}}
                                        <option value=""></option>
                                        @foreach ($bidangOptions as $option)
                                            <option value="{{ $option['id'] }}"
                                                    data-parent="{{ $option['parent_id'] ?? '' }}">
                                                {{ str_repeat('— ', max(0, $option['depth'] - 1)) }}{{ $option['nama'] }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                                @if ($lockedBidangId)
                                    <div class="form-hint flex">
                                        <i class="fas fa-lock"></i> Terkunci ke unit kerja Anda
                                    </div>
                                    {{-- select disabled tidak dikirim browser →
                                         kirim nilai via hidden input. --}}
                                    <input type="hidden" name="bidang_id" value="{{ $lockedBidangId }}">
                                @else
                                    <div class="form-hint flex">
                                        <i class="fas fa-sitemap"></i> Pilih bidang dari Master Bidang
                                    </div>
                                @endif
                            </div>
                        </div>

                        <div class="col-md-4">
                            <div class="form-group">
                                <label class="form-group-label pln-label-sr" for="wlEditSubBidang">
                                    Sub-Bidang <span class="optional">(opsional)</span>
                                </label>
                                <div class="pln-select-wrap">
                                    <span class="pln-field-float">Sub-Bidang <span class="optional">(opsional)</span></span>
                                    <select id="wlEditSubBidang" name="jabatan_id" class="form-input"
                                            data-show-empty="1"
                                            @if ($lockedBidangId) disabled @endif>
                                        <option value="">Semua Sub-Bidang</option>
                                        @foreach ($subBidangOptions as $option)
                                            <option value="{{ $option['id'] }}"
                                                    data-parent="{{ $option['parent_id'] }}">
                                                {{ $option['nama'] }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="form-hint flex">
                                    <i class="fas fa-sitemap"></i> Jabatan koordinator/manajerial — bawahan otomatis tercakup
                                </div>
                            </div>
                        </div>

                        <div class="col-md-3">
                            <div class="form-hint flex" style="align-items:flex-start;">
                                <i class="fas fa-user-lock" style="margin-top:2px;"></i>
                                <span>Sub-Bidang dipilih → jabatan itu + seluruh bawahannya otomatis mendapat akses. Kosong → seluruh pegawai Bidang.</span>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-group-label">Status Link</label>
                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <label class="wl-modal-status">
                            <input type="radio" name="is_active" value="1" id="wlEditActive" checked>
                            <span><i class="fas fa-eye me-1" style="color: var(--pln-cyan);"></i> Aktif</span>
                        </label>
                        <label class="wl-modal-status">
                            <input type="radio" name="is_active" value="0" id="wlEditInactive">
                            <span><i class="fas fa-eye-slash me-1" style="color: #9ca3af;"></i> Nonaktif</span>
                        </label>
                        {{-- Nilai is_active yang benar-benar dikirim: divalidasi
                             JS terhadap radio, lalu ditimpa sebelum fetch. --}}
                        <input type="hidden" name="is_active_confirmed" id="wlEditActiveConfirmed" value="1">
                    </div>
                </div>
            </div>

            <div class="worklink-edit-footer">
                <div class="worklink-edit-info">
                    <i class="fas fa-circle-info"></i> Perubahan tersimpan tanpa memuat ulang halaman
                </div>
                <div class="worklink-edit-actions">
                    <button type="button" class="worklink-edit-btn cancel" onclick="closeWorkLinkEditModal()">Batal</button>
                    <button type="submit" class="worklink-edit-btn save" id="workLinkEditSubmit">
                        <i class="fas fa-save"></i> Simpan Perubahan
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

{{-- Script inline — WAJIB di dalam content agar router.js
     mengeksekusi ulang setelah navigasi SPA. --}}
<script>
    (function() {
        const searchInput = document.getElementById('searchInput');
        const filterCategory = document.getElementById('filterCategory');
        const filterStatus = document.getElementById('filterStatus');
        const rows = document.querySelectorAll('tbody tr[data-title]');

        function applyFilters() {
            const search = (searchInput?.value ?? '').toLowerCase();
            const category = filterCategory?.value ?? '';
            const status = filterStatus?.value ?? '';

            rows.forEach(function(row) {
                const title = row.dataset.title || '';
                const url = row.dataset.url || '';
                const rowCategory = row.dataset.category || '';
                const rowStatus = row.dataset.status || '';

                const matchSearch = !search || title.includes(search) || url.includes(search);
                const matchCategory = !category || rowCategory === category;
                const matchStatus = !status || rowStatus === status;

                row.style.display = (matchSearch && matchCategory && matchStatus) ? '' : 'none';
            });
        }

        searchInput?.addEventListener('input', applyFilters);
        filterCategory?.addEventListener('change', applyFilters);
        filterStatus?.addEventListener('change', applyFilters);
    })();

    /* ============================================================
       CLEAN DROPDOWN (pola EnhancedSelect form Pengguna) — modal
       edit: dropdown Bidang memakai panel list custom
       (.pln-dd-panel): floating label DI DALAM box, TANPA kotak
       pencarian, tanpa opsi placeholder, dan SELALU terbuka ke bawah
       (auto-scroll bila ruang sempit, tidak pernah flip).
       Binding per-instance DOM (form.dataset) supaya router.js SPA
       swap selalu me-rebind pada DOM baru.
       ============================================================ */
    (function () {
        const form = document.getElementById('workLinkEditForm');
        if (!form || form.dataset.wlEditDdBound) return;
        form.dataset.wlEditDdBound = '1';

        const selects = Array.prototype.slice.call(form.querySelectorAll('.pln-select-wrap select.form-input'));
        if (!selects.length) return;

        let openPanel = null, ownerSelect = null, ownerWrap = null;
        let resultsBox = null, focusIndex = -1, items = [];
        const MIN_BELOW = 96, MAX_HEIGHT = 320;
        let suppressScrollClose = false;

        function syncFieldState(select) {
            select.classList.toggle('is-empty', select.value === '');
        }

        function syncAll() { selects.forEach(syncFieldState); }
        syncAll();
        window.__wlEditDdSync = syncAll;   // dipanggil open()/close() modal

        function closePanel() {
            if (openPanel) { openPanel.remove(); openPanel = null; }
            if (ownerWrap) ownerWrap.classList.remove('is-open');
            ownerWrap = null; ownerSelect = null;
            focusIndex = -1; items = []; resultsBox = null;
        }

        function setFocus(index) {
            items.forEach(el => el.classList.remove('is-focused'));
            focusIndex = index;
            if (items[focusIndex]) {
                items[focusIndex].classList.add('is-focused');
                items[focusIndex].scrollIntoView({ block: 'nearest' });
            }
        }

        function buildItems() {
            items = [];
            // Opsi placeholder (value kosong) TIDAK tampil di panel —
            // kecuali select Sub-Bidang (data-show-empty): "Semua
            // Sub-Bidang" tetap bisa dipilih.
            const opts = Array.from(ownerSelect.options).filter(opt => {
                if (opt.hidden) return false;
                return opt.value !== '' || ownerSelect.dataset.showEmpty === '1';
            });
            if (!opts.length) {
                const emptyNote = document.createElement('div');
                emptyNote.className = 'pln-dd-empty';
                emptyNote.textContent = 'Tidak ada pilihan';
                resultsBox.appendChild(emptyNote);
                return;
            }
            opts.forEach(function (opt) {
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'pln-dd-item';

                const label = document.createElement('span');
                label.textContent = opt.textContent.trim();
                btn.appendChild(label);

                if (opt.selected) {
                    const check = document.createElement('span');
                    check.className = 'pln-dd-check';
                    check.innerHTML = '<i class="fas fa-check"></i>';
                    btn.appendChild(check);
                    btn.classList.add('is-selected');
                }
                if (opt.disabled) btn.disabled = true;

                btn.addEventListener('click', function () {
                    if (opt.disabled) return;
                    ownerSelect.value = opt.value;
                    // Dispatch 'input' + 'change' — toggle Khusus modal,
                    // syncIconPreview ikut terpanggil.
                    ownerSelect.dispatchEvent(new Event('input', { bubbles: true }));
                    ownerSelect.dispatchEvent(new Event('change', { bubbles: true }));
                    closePanel();
                    ownerSelect.focus();
                });

                resultsBox.appendChild(btn);
                items.push(btn);
            });
        }

        function openPanelFor(select) {
            closePanel();

            // SELALU ke bawah: bila ruang di bawah sempit, scroll halaman
            // dulu — panel tidak pernah flip ke atas / menutupi input.
            let rect = select.getBoundingClientRect();
            let below = window.innerHeight - rect.bottom;
            if (below < MIN_BELOW) {
                suppressScrollClose = true;
                window.scrollBy({ top: (MIN_BELOW + 120) - below, behavior: 'instant' });
                requestAnimationFrame(() => requestAnimationFrame(() => { suppressScrollClose = false; }));
                rect = select.getBoundingClientRect();
                below = window.innerHeight - rect.bottom;
            }

            const panel = document.createElement('div');
            panel.className = 'pln-dd-panel';
            panel.style.left = Math.round(rect.left) + 'px';
            // LEBAR 100% kontrol — persis sejajar input box (tanpa min-width).
            panel.style.width = Math.round(rect.width) + 'px';
            // Margin-top 6px antara input box & panel melayang.
            panel.style.top = Math.round(rect.bottom + 6) + 'px';
            panel.style.maxHeight = Math.max(140, Math.min(MAX_HEIGHT, below - 16)) + 'px';

            resultsBox = document.createElement('div');
            resultsBox.className = 'pln-dd-results';
            panel.appendChild(resultsBox);
            document.body.appendChild(panel);

            openPanel = panel;
            ownerSelect = select;
            ownerWrap = select.closest('.pln-select-wrap');
            ownerWrap?.classList.add('is-open');
            buildItems();

            const selectedIdx = items.findIndex(el => el.classList.contains('is-selected'));
            setFocus(selectedIdx >= 0 ? selectedIdx : 0);
            select.focus();
        }

        selects.forEach(function (select) {
            syncFieldState(select);

            select.addEventListener('mousedown', function (e) {
                if (select.disabled) return;
                e.preventDefault();
                if (openPanel && ownerSelect === select) { closePanel(); return; }
                if (openPanel) closePanel();
                openPanelFor(select);
            });

            select.addEventListener('keydown', function (e) {
                if (select.disabled) return;
                const key = e.key;
                if (openPanel && ownerSelect === select) {
                    if (key === 'ArrowDown') { e.preventDefault(); if (items.length) setFocus(Math.min(focusIndex + 1, items.length - 1)); }
                    else if (key === 'ArrowUp') { e.preventDefault(); if (items.length) setFocus(Math.max(focusIndex - 1, 0)); }
                    else if (key === 'Enter') { e.preventDefault(); if (items[focusIndex] && !items[focusIndex].disabled) items[focusIndex].click(); }
                    else if (key === 'Escape') { e.preventDefault(); e.stopPropagation(); closePanel(); }
                    else if (key === 'Tab') { closePanel(); }
                    return;
                }
                if (['Enter', ' ', 'ArrowDown', 'ArrowUp'].includes(key)) {
                    e.preventDefault();
                    openPanelFor(select);
                } else if (key.length === 1) {
                    closePanel();
                }
            });
        });

        // Sinkron is-empty saat nilai berubah lewat jalur mana pun
        // (panel custom, reset form, populate open()).
        form.addEventListener('change', syncAll);

        document.addEventListener('mousedown', function (e) {
            if (!openPanel) return;
            if (e.target === ownerSelect || ownerSelect.contains(e.target) || openPanel.contains(e.target)) return;
            closePanel();
        }, true);

        window.addEventListener('scroll', function () {
            if (!suppressScrollClose) closePanel();
        }, { passive: true });
        window.addEventListener('resize', closePanel);
        window.addEventListener('pagehide', closePanel);
    })();

    if (!window.__workLinkDeleteModalBound) {
        window.__workLinkDeleteModalBound = true;

        window.openWorkLinkDeleteModal = function(btn, url, title) {
            const row = btn ? btn.closest('tr') : null;

            // HAK AKSES: link milik bidang sendiri, 'umum', atau Super Admin?
            // Admin Bidang + link khusus bidang lain → blokir via SweetAlert
            // toast, TANPA membuka modal konfirmasi hapus.
            if (row && row.dataset.canEdit !== 'true') {
                // SweetAlert mandiri (showToast milik closure modal edit,
                // tidak terjangkau dari sini).
                if (typeof Swal !== 'undefined') {
                    Swal.fire({
                        toast: true,
                        position: 'top-end',
                        icon: 'warning',
                        title: 'Akses Dibatasi: Anda hanya dapat mengelola data milik bidang Anda.',
                        showConfirmButton: false,
                        timer: 2600,
                        timerProgressBar: true
                    });
                }
                return;   // ← modal hapus tidak dibuka
            }

            const modal = document.getElementById('deleteWorkLinkModal');
            document.getElementById('deleteWorkLinkTitle').textContent = title || '';
            document.getElementById('deleteWorkLinkForm').action = url || '';
            modal.classList.add('show');
            document.body.style.overflow = 'hidden';
        };

        window.closeWorkLinkDeleteModal = function() {
            document.getElementById('deleteWorkLinkModal').classList.remove('show');
            document.body.style.overflow = '';
        };

        document.getElementById('deleteWorkLinkModal')?.addEventListener('click', function(e) {
            if (e.target === this) closeWorkLinkDeleteModal();
        });

        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape' && document.getElementById('deleteWorkLinkModal')?.classList.contains('show')) {
                closeWorkLinkDeleteModal();
            }
        });
    }

    /* ============================================================
       EDIT MODAL — pop-up update tanpa pindah halaman
       ------------------------------------------------------------
       - Tombol Edit ada di semua baris untuk semua role.
       - Link milik bidang sendiri (atau Super Admin) → modal
         terisi data link otomatis dari data-link baris tabel.
       - Link 'umum' / milik bidang lain → TIDAK pindah halaman
         (tidak ada redirect ke /edit), cukup SweetAlert
         "Akses Dibatasi".
       - Submit → AJAX PUT → baris tabel diperbarui di tempat
         tanpa reload browser.
       ============================================================ */
    if (!window.__workLinkEditModalBound) {
        window.__workLinkEditModalBound = true;

        const WlEdit = (function() {
            const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';

            let currentRow = null;
            let currentId  = null;

            /* Referensi DOM di-lookup DINAMIS (pola delete modal):
               router.js mengganti konten halaman saat navigasi SPA —
               elemen yang di-cache di closure menjadi basi. */
            const overlayEl      = () => document.getElementById('workLinkEditModal');
            const formEl         = () => document.getElementById('workLinkEditForm');
            const panelEl        = () => document.getElementById('wlEditTargetPanel');
            const bidangSelEl    = () => document.getElementById('wlEditBidang');
            const subBidangSelEl = () => document.getElementById('wlEditSubBidang');
            const submitBtnEl    = () => document.getElementById('workLinkEditSubmit');

            /* ---- Sub-Bidang mengikuti Bidang terpilih (data-parent
               dari Master Bidang). Kosong = seluruh sub-bidang. ---- */
            function syncSubBidangOptions() {
                const bidangSel = bidangSelEl();
                const subSel    = subBidangSelEl();
                if (!subSel) return;

                const parentId = (bidangSel?.value ?? '').trim();
                const current  = subSel.value;
                let keep       = current === '';

                Array.from(subSel.options).forEach(function (opt) {
                    if (opt.value === '') return;

                    const match = parentId !== '' && opt.dataset.parent === parentId;
                    opt.hidden   = !match;
                    opt.disabled = !match;

                    if (match && opt.value === current) keep = true;
                });

                if (!keep) subSel.value = '';
                subSel.classList.toggle('is-empty', !subSel.value);
            }

            /* ---- Baris tabel: pemetaan kolom <- payload link ---- */
            function ownerLabel(link) {
                if (link.category === 'umum') return '—';
                return link.bidang_label || link.department || '-';
            }

            function targetLevelLabel(link) {
                if (link.category === 'umum') return '—';
                if (link.jabatan_label) return 'Sub: ' + link.jabatan_label;
                if (link.bidang_parent_label) return 'Sub dari ' + link.bidang_parent_label;
                if (link.sub_department) return 'Sub-bidang';
                return 'Seluruh bidang';
            }

            /* ---- Class <i> ikon: dukung nilai DB lama ('fa-link') dan
               baru ('fa-solid fa-link') sekaligus. ---- */
            function iconClass(icon) {
                const val = (icon || '').trim() || 'fa-solid fa-link';
                return /^fa-(solid|regular|light|thin|duotone|brands)(\s|$)/.test(val)
                    ? val
                    : 'fa-solid ' + val;
            }

            function updateRow(link) {
                const row = currentRow;
                if (!row) return;

                row.dataset.title    = (link.title || '').toLowerCase();
                row.dataset.url      = (link.url || '').toLowerCase();
                row.dataset.category = link.category;
                row.dataset.status   = link.is_active ? 'aktif' : 'nonaktif';

                // Kolom Nama + deskripsi
                const nameEl = row.querySelector('.worklink-name');
                if (nameEl) nameEl.textContent = link.title || '';
                const descEl = row.querySelector('.worklink-desc');
                if (descEl) {
                    if (link.description) {
                        descEl.textContent = link.description;
                        descEl.style.display = '';
                    } else {
                        descEl.style.display = 'none';
                    }
                }

                // Icon
                const iconEl = row.querySelector('.worklink-icon i');
                if (iconEl) iconEl.className = iconClass(link.icon);

                // URL
                const urlEl = row.querySelector('a.worklink-url');
                if (urlEl) {
                    urlEl.href = link.url || '#';
                    urlEl.textContent = link.url || '';
                    urlEl.title = link.url || '';
                }

                // Badge kategori
                const catEl = row.querySelector('.worklink-badge');
                if (catEl) {
                    catEl.className = 'worklink-badge ' + (link.category === 'umum' ? 'umum' : 'khusus');
                    catEl.textContent = link.category === 'umum' ? 'All' : 'Khusus';
                }

                // Target bidang / sub-bidang
                const cells = row.querySelectorAll('td');
                if (cells[3]) cells[3].querySelector('.target-cell').textContent = ownerLabel(link);
                if (cells[4]) cells[4].querySelector('.target-cell').textContent = targetLevelLabel(link);

                // Badge status
                const stEl = row.querySelector('.worklink-status-badge');
                if (stEl) {
                    stEl.className = 'worklink-status-badge ' + (link.is_active ? 'aktif' : 'nonaktif');
                    stEl.textContent = link.is_active ? 'Aktif' : 'Nonaktif';
                }
            }

            /* ---- Stat chips (Total/Aktif/Nonaktif) ikut bergeser bila
               status aktif berubah lewat modal — tanpa reload ---- */
            function updateStats(wasActive, nowActive) {
                if (wasActive === nowActive) return;
                const numbers = document.querySelectorAll('.stat-chip .stat-number');
                if (numbers.length < 3) return;
                const aktif    = parseInt(numbers[1].textContent, 10) || 0;
                const nonaktif = parseInt(numbers[2].textContent, 10) || 0;
                if (nowActive) {
                    numbers[1].textContent = aktif + 1;
                    numbers[2].textContent = Math.max(0, nonaktif - 1);
                } else {
                    numbers[1].textContent = Math.max(0, aktif - 1);
                    numbers[2].textContent = nonaktif + 1;
                }
            }

            /* ---- Toggle panel target sesuai kategori ---- */
            function togglePanel() {
                const panel = panelEl(), form = formEl();
                if (!panel || !form) return;
                panel.classList.toggle('hidden-panel',
                    !(form.querySelector('input[name="category"]:checked')?.value === 'khusus'));
            }

            /* ---- Preview ikon live (select ↔ kotak preview).
               Nilai opsi sudah class lengkap, mis. 'fa-solid fa-link'. ---- */
            function syncIconPreview() {
                const form = formEl();
                const sel = form?.querySelector('[name="icon"]');
                const el = document.getElementById('wlEditIconPreviewEl');
                if (sel && el) el.className = iconClass(sel.value);
            }

            /* ---- Live validation: bersihkan border merah begitu
               field diisi ulang (bukan hanya saat submit) ---- */
            function clearInvalidIfFilled(input) {
                if (input && input.classList.contains('is-invalid') && input.value.trim()) {
                    input.classList.remove('is-invalid');
                }
            }

            function open(row) {
                const form = formEl(), overlay = overlayEl();
                const bidangSel = bidangSelEl();
                if (!form || !overlay) return;

                currentRow = row;
                currentId = row.dataset.id || null;

                let link = {};
                try { link = JSON.parse(row.dataset.link); } catch (e) { link = {}; }

                // ---- POPULATE DATA EXISTING (edit mode) ----
                // Reset state error: jangan ada border merah sebelum
                // user benar-benar berinteraksi/men-submit.
                form.querySelectorAll('.is-invalid').forEach(function(el) {
                    el.classList.remove('is-invalid');
                });

                form.querySelector('[name="title"]').value       = link.title || '';
                form.querySelector('[name="url"]').value         = link.url || '';
                form.querySelector('[name="description"]').value = link.description || '';
                const iconSel = form.querySelector('[name="icon"]');
                if (iconSel) {
                    iconSel.value = iconClass(link.icon);
                    // Nilai legacy di luar 8 opsi utama → kembali ke opsi pertama.
                    if (iconSel.selectedIndex < 0) iconSel.selectedIndex = 0;
                }

                const cat = link.category === 'khusus' ? 'khusus' : 'umum';
                const catRadio = form.querySelector('input[name="category"][value="' + cat + '"]');
                if (catRadio) catRadio.checked = true;

                const subSel = subBidangSelEl();

                // Bidang = baris Master Bidang target; Sub-Bidang = baris
                // Master Jabatan yang berelasi (bila ada).
                const bidang = cat === 'khusus' && link.bidang_id ? String(link.bidang_id) : '';
                const sub    = cat === 'khusus' && link.jabatan_id ? String(link.jabatan_id) : '';

                if (bidangSel) bidangSel.value = bidang;   // nilai hidden tetap dipakai bila select disabled
                if (subSel) subSel.value = sub;

                // Status Link: radio di-populate + hidden input disinkronkan
                // (nilai ini yang dipakai payload — lihat handleSubmit).
                const activeVal = link.is_active ? '1' : '0';
                const activeRadio = form.querySelector('input[name="is_active"][value="' + activeVal + '"]');
                if (activeRadio) activeRadio.checked = true;
                const confirmed = form.querySelector('#wlEditActiveConfirmed');
                if (confirmed) confirmed.value = activeVal;

                syncIconPreview();
                syncSubBidangOptions();
                togglePanel();
                window.__wlEditDdSync?.();   // floating-label ikut nilai populate
                form.action = '{{ url('admin/work-links') }}/' + currentId;

                overlay.classList.add('show');
                overlay.setAttribute('aria-hidden', 'false');
                document.body.style.overflow = 'hidden';
                form.querySelector('[name="title"]').focus();
            }

            function close() {
                const overlay = overlayEl();
                if (overlay) {
                    overlay.classList.remove('show');
                    overlay.setAttribute('aria-hidden', 'true');
                }

                /* ---- CLEANUP: reset form + state error ----
                   open() mengisi ulang semua field dari data-link baris,
                   jadi reset di sini aman & mencegah state basi. */
                const form = formEl();
                if (form) {
                    form.querySelectorAll('.is-invalid').forEach(function(el) {
                        el.classList.remove('is-invalid');
                    });
                    form.reset();
                    const confirmed = form.querySelector('#wlEditActiveConfirmed');
                    if (confirmed) confirmed.value = '1';
                    window.__wlEditDdSync?.();   // floating-label kembali "kosong"
                }

                document.body.style.overflow = '';   // lepaskan lock scroll halaman
                currentRow = null;
                currentId = null;
            }

            function showToast(icon, title) {
                if (typeof Swal === 'undefined') return;
                var isSuccess = icon === 'success' || (title && title.toLowerCase().indexOf('berhasil') !== -1);
                if (isSuccess && title && title.toLowerCase().indexOf('diperbarui') !== -1) {
                    Swal.fire({
                        icon: 'success',
                        title: 'Berhasil!',
                        text: title,
                        showConfirmButton: false,
                        timer: 1500,
                        customClass: {
                            popup: 'rounded-4 shadow-lg'
                        }
                    });
                    return;
                }
                Swal.fire({
                    icon: icon,
                    title: icon === 'success' ? 'Berhasil!' : (icon === 'warning' ? 'Perhatian' : (icon === 'error' ? 'Gagal' : 'Info')),
                    text: title,
                    showConfirmButton: false,
                    timer: icon === 'success' ? 1500 : 2200,
                    customClass: {
                        popup: 'rounded-4 shadow-lg'
                    }
                });
            }

            /* ---- Submit AJAX → PUT JSON → update baris di tempat ---- */
            function handleSubmit(e) {
                const form = formEl();
                if (!form) return;
                e.preventDefault();

                // Validasi ringan (pola validasi form utama)
                const titleInput = form.querySelector('[name="title"]');
                const urlInput   = form.querySelector('[name="url"]');
                const bidangSel  = bidangSelEl();
                const subSel     = subBidangSelEl();
                const submitBtn  = submitBtnEl();
                let firstInvalid = null;

                [titleInput, urlInput].forEach(function(inp) {
                    const empty = !(inp?.value ?? '').trim();
                    inp?.classList.toggle('is-invalid', empty);
                    if (empty && !firstInvalid) firstInvalid = inp;
                });

                const bidangValue = (bidangSel && !bidangSel.disabled)
                    ? (bidangSel.value || '')
                    : (form.querySelector('input[name="bidang_id"][type="hidden"]')?.value || '');

                if (form.querySelector('input[name="category"]:checked')?.value === 'khusus'
                    && !bidangValue) {
                    bidangSel?.classList.add('is-invalid');
                    firstInvalid = firstInvalid || bidangSel;
                } else {
                    bidangSel?.classList.remove('is-invalid');
                }

                if (firstInvalid) {
                    firstInvalid.focus();
                    return;
                }

                // ---- STATUS LINK: sumber kebenaran = posisi radio saat
                // submit (bukan hidden input statis) — nilainya ditimpa
                // di sini sebelum fetch. Radio visual tetap yang menentukan.
                const activeConfirmed = form.querySelector('#wlEditActiveConfirmed');
                const isActive = form.querySelector('input[name="is_active"]:checked')?.value === '1';
                if (activeConfirmed) activeConfirmed.value = isActive ? '1' : '0';

                const payload = {
                    title:         titleInput.value.trim(),
                    url:           urlInput.value.trim(),
                    description:   form.querySelector('[name="description"]').value.trim(),
                    icon:          form.querySelector('[name="icon"]').value,
                    category:      form.querySelector('input[name="category"]:checked')?.value || 'umum',
                    bidang_id:     bidangValue || null,
                    jabatan_id:    (subSel && !subSel.disabled && subSel.value) ? subSel.value : null,
                    is_active:     isActive            // ← sebelumnya TIDAK PERNAH terkirim (bug)
                };
                if (payload.category === 'umum') {
                    payload.bidang_id = null;
                    payload.jabatan_id = null;
                }

                if (submitBtn) submitBtn.disabled = true;

                fetch(form.action, {
                    method: 'PUT',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrf,
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    body: JSON.stringify(payload)
                })
                .then(function(res) {
                    if (res.status === 403) {
                        throw { accessDenied: true };
                    }
                    return res.json().catch(function() {
                        throw new Error('Terjadi kesalahan server (HTTP ' + res.status + ').');
                    });
                })
                .then(function(data) {
                    if (!data.success) {
                        throw new Error(data.message || 'Gagal memperbarui Link Kerja.');
                    }
                    updateStats(currentRow?.dataset.status === 'aktif', !!data.link.is_active);
                    updateRow(data.link);
                    close();
                    if (typeof Swal !== 'undefined') {
                        Swal.fire({
                            icon: 'success',
                            title: 'Berhasil!',
                            text: data.message || 'Link Kerja berhasil diperbarui.',
                            showConfirmButton: false,
                            timer: 1500,
                            customClass: {
                                popup: 'rounded-4 shadow-lg'
                            }
                        });
                    } else {
                        showToast('success', data.message || 'Link Kerja berhasil diperbarui.');
                    }
                })
                .catch(function(err) {
                    if (err && err.accessDenied) {
                        showToast('warning', 'Akses Dibatasi: data ini bukan milik bidang Anda.');
                        close();
                        return;
                    }
                    showToast('error', (err && err.message) ? err.message : 'Terjadi kesalahan jaringan.');
                })
                .finally(function() {
                    if (submitBtn) submitBtn.disabled = false;
                });
            };

            /* ---- Listener global (document-level, tahan SPA swap): ----
               submit form modal, interaksi kategori/bidang, overlay & Escape. */
            document.addEventListener('submit', function(e) {
                if (e.target && e.target.id === 'workLinkEditForm') handleSubmit(e);
            });

            document.addEventListener('change', function(e) {
                const form = formEl();
                if (!form || !form.contains(e.target)) return;

                // Kategori: All → sembunyikan target; Khusus → tampilkan
                if (e.target.name === 'category') togglePanel();

                // Bidang berubah → daftar Sub-Bidang ikut menyesuaikan
                if (e.target.name === 'bidang_id') syncSubBidangOptions();

                // Select Icon: update preview realtime
                if (e.target.name === 'icon') syncIconPreview();
            });

            document.addEventListener('input', function(e) {
                const form = formEl();
                if (!form || !form.contains(e.target)) return;
                if (e.target.name === 'title' || e.target.name === 'url') {
                    clearInvalidIfFilled(e.target);
                }
            });

            document.addEventListener('click', function(e) {
                const overlay = overlayEl();
                if (!overlay || !overlay.classList.contains('show')) return;

                // Klik pada area gelap (di luar dialog) → tutup
                if (e.target === overlay) { close(); return; }

                // Fallback: tombol Close (X) header & tombol Batal footer.
                // (Inline onclick memanggil window.closeWorkLinkEditModal;
                //  delegasi ini cadangan bila inline handler gagal dipanggil.)
                if (e.target.closest('.worklink-edit-close, .worklink-edit-btn.cancel')) {
                    e.preventDefault();
                    close();
                }
            });

            document.addEventListener('keydown', function(e) {
                const overlay = overlayEl();
                if (e.key === 'Escape' && overlay?.classList.contains('show')) close();
            });

            return { open: open, close: close, togglePanel: togglePanel };
        })();

        /* ============================================================
           API GLOBAL — dipanggil inline onclick di markup.
           closeWorkLinkEditModal WAJIB ada: tombol Close (X) & Batal
           memanggilnya; sebelumnya fungsi ini tidak pernah didefinisikan
           → ReferenceError → modal tak bisa ditutup.
           ============================================================ */
        window.closeWorkLinkEditModal = function() {
            WlEdit.close();
        };

        window.openWorkLinkEditModal = function(btn) {
            const row = btn.closest('tr');
            if (!row) return;

            // HAK AKSES: link milik bidang sendiri, 'umum', (atau Super Admin)?
            // Admin Bidang + link khusus bidang lain → blokir via SweetAlert
            // toast/modal, TANPA redirect ke /admin/work-links/{id}/edit.
            if (row.dataset.canEdit !== 'true') {
                if (typeof Swal !== 'undefined') {
                    Swal.fire({
                        icon: 'warning',
                        title: 'Akses Dibatasi',
                        text: 'Anda hanya dapat mengelola data milik bidang Anda.',
                        showConfirmButton: false,
                        timer: 2000,
                        customClass: {
                            popup: 'rounded-4 shadow-lg'
                        }
                    });
                }
                return;   // ← tidak ada navigasi apa pun
            }

            WlEdit.open(row);
        };
    }
</script>
@endsection
