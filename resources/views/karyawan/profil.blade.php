@extends('layouts.karyawan')

@section('title', 'Profil Saya — Portal Karyawan')

@push('styles')
<style>
    /* ============ PROFIL KARYAWAN — RINGKAS SATU LAYAR ============ */
    .profil-page .kry-breadcrumb { margin-bottom: 8px; }
    .profil-page .kry-page-head { margin-bottom: 14px; }
    .profil-page .kry-page-head h1 { font-size: 1.35rem; margin-bottom: 3px; }
    .profil-page .kry-page-head p { font-size: 0.82rem; }

    .profil-page .kry-profile-grid {
        grid-template-columns: minmax(255px, 32%) 1fr;
        gap: 18px;
        align-items: stretch;
    }

    .profil-page .kry-card {
        box-shadow: none;
        border-radius: 14px;
    }

    /* ---- Kartu ringkasan profil (kiri) ---- */
    .profil-page .kry-profile-side {
        padding: 22px 20px;
        display: flex;
        flex-direction: column;
        align-items: center;
        text-align: center;
    }

    .profil-page .kry-profile-avatar {
        width: 66px;
        height: 66px;
        font-size: 1.3rem;
        margin-bottom: 10px;
    }

    .profil-page .kry-profile-side h2 {
        margin: 0 0 2px;
        font-size: 1rem;
        line-height: 1.3;
    }

    .profil-page .profil-email {
        margin: 0 0 10px;
        font-size: 0.78rem;
        color: var(--kry-muted);
        word-break: break-word;
    }

    .profil-page .kry-profile-side .kry-role-badge {
        font-size: 0.7rem;
        padding: 3px 12px;
    }

    .profil-page .profil-role-badge {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        margin-top: 9px;
        padding: 4px 12px;
        border-radius: 999px;
        background: #e6f6f9;
        border: 1px solid #9ad9e3;
        color: #0b6b7a;
        font-size: 0.74rem;
        font-weight: 600;
        line-height: 1.4;
    }

    .profil-page .profil-role-badge i {
        font-size: 0.72rem;
    }

    .profil-page .profil-role-badge strong {
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: 0.4px;
    }

    html.theme-dark .profil-page .profil-role-badge {
        background: rgba(111, 203, 224, 0.14);
        border-color: rgba(111, 203, 224, 0.4);
        color: #9be3ef;
    }

    .profil-page .profil-side-divider {
        width: 100%;
        border: none;
        border-top: 1px solid var(--kry-line);
        margin: 14px 0;
    }

    .profil-page .profil-meta {
        width: 100%;
        display: flex;
        flex-direction: column;
        gap: 8px;
        text-align: left;
        font-size: 0.8rem;
        color: var(--kry-muted);
    }

    .profil-page .profil-meta span {
        display: flex;
        align-items: flex-start;
        gap: 8px;
        line-height: 1.4;
    }

    .profil-page .profil-meta i {
        width: 16px;
        margin-top: 3px;
        color: var(--kry-teal);
        flex-shrink: 0;
    }

    /* ---- Kartu informasi akun (kanan) ---- */
    .profil-page .kry-profile-form {
        padding: 22px 24px;
        display: flex;
        flex-direction: column;
    }

    .profil-page .kry-profile-form h3 {
        display: flex;
        align-items: center;
        gap: 7px;
        margin: 0 0 14px;
        font-size: 0.95rem;
    }

    .profil-page .kry-profile-form h3 i { color: var(--kry-teal); }

    .profil-form-grid {
        display: grid;
        grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
        gap: 13px 16px;
        align-items: start;
    }

    .profil-form-grid .kry-field { margin-bottom: 0; min-width: 0; }

    .profil-page .kry-field label {
        margin-bottom: 5px;
        font-size: 0.78rem;
    }

    .profil-page .kry-input {
        padding: 9px 12px;
        font-size: 0.85rem;
        border-radius: 9px;
    }

    .profil-page textarea.kry-input {
        resize: vertical;
        min-height: 68px;
        line-height: 1.45;
    }

    .profil-input-lock {
        position: relative;
    }

    .profil-input-lock .kry-input { padding-right: 34px; }

    .profil-input-lock > i {
        position: absolute;
        right: 12px;
        top: 50%;
        transform: translateY(-50%);
        font-size: 0.72rem;
        color: var(--kry-muted);
        pointer-events: none;
    }

    /* ---- Mode lihat: field terkunci tampak jelas ---- */
    .profil-page .kry-input[readonly] {
        background: var(--kry-bg);
        color: var(--kry-muted);
        border-color: var(--kry-line);
        cursor: default;
        box-shadow: none;
    }

    .profil-page .kry-input[readonly]:focus {
        border-color: var(--kry-line);
        box-shadow: none;
        outline: none;
    }

    .profil-page [hidden] { display: none !important; }

    /* ---- Action bar bawah ---- */
    .profil-action-bar {
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 10px;
        margin-top: 16px;
        padding-top: 14px;
        border-top: 1px solid var(--kry-line);
    }

    .profil-action-group {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 10px;
    }

    .profil-btn-outline {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        padding: 10px 18px;
        font-family: inherit;
        font-size: 0.84rem;
        font-weight: 700;
        color: var(--kry-teal-dark);
        background: #fff;
        border: 1px solid var(--kry-teal);
        border-radius: 10px;
        cursor: pointer;
        transition: background .18s ease, color .18s ease;
    }

    .profil-btn-outline:hover {
        background: var(--kry-teal-soft);
        color: var(--kry-teal-dark);
    }

    .profil-action-bar .kry-btn-primary {
        padding: 10px 20px;
        font-size: 0.84rem;
    }

    /* ---- Modal Ganti Kata Sandi ---- */
    .profil-modal[hidden] { display: none; }

    .profil-modal {
        position: fixed;
        inset: 0;
        z-index: 2000;
        display: flex;
        align-items: center;
        justify-content: center;
        padding: 20px;
        background: rgba(15, 23, 42, 0.45);
    }

    .profil-modal-card {
        width: min(430px, 100%);
        max-height: calc(100vh - 40px);
        overflow-y: auto;
        background: #fff;
        border: 1px solid var(--kry-line);
        border-radius: 16px;
        padding: 20px 22px;
        box-shadow: 0 12px 32px rgba(15, 23, 42, 0.18);
    }

    .profil-modal-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        margin-bottom: 14px;
    }

    .profil-modal-head h3 {
        display: flex;
        align-items: center;
        gap: 7px;
        margin: 0;
        font-size: 0.95rem;
        font-weight: 800;
        color: var(--kry-teal-deep);
    }

    .profil-modal-head h3 i { color: var(--kry-teal); }

    .profil-modal-close {
        width: 30px;
        height: 30px;
        border: 1px solid var(--kry-line);
        border-radius: 8px;
        background: #fff;
        color: var(--kry-muted);
        cursor: pointer;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        transition: background .15s ease, color .15s ease;
    }

    .profil-modal-close:hover {
        background: var(--kry-bg);
        color: var(--kry-text);
    }

    .profil-modal-body {
        display: flex;
        flex-direction: column;
        gap: 12px;
    }

    .profil-modal-body .kry-field { margin-bottom: 0; }

    .profil-modal-foot {
        display: flex;
        justify-content: flex-end;
        gap: 10px;
        margin-top: 16px;
        padding-top: 14px;
        border-top: 1px solid var(--kry-line);
    }

    .profil-modal-foot .profil-btn-outline { padding: 9px 16px; }
    .profil-modal-foot .kry-btn-primary { padding: 9px 18px; }

    body.profil-modal-open { overflow: hidden; }

    /* ---- Responsif: menumpuk 1 kolom di layar kecil ---- */
    @media (max-width: 900px) {
        .profil-page .kry-profile-grid { grid-template-columns: 1fr; }
        .profil-page .kry-profile-side { align-items: flex-start; text-align: left; }
        .profil-page .profil-side-divider { margin: 12px 0; }
    }

    @media (max-width: 640px) {
        .profil-form-grid { grid-template-columns: 1fr; }
        .profil-action-bar { flex-direction: column-reverse; align-items: stretch; }
        .profil-action-group { flex-direction: column-reverse; width: 100%; }
        .profil-action-bar .profil-btn-outline,
        .profil-action-bar .kry-btn-primary { justify-content: center; width: 100%; }
        .profil-modal-foot { flex-direction: column-reverse; }
        .profil-modal-foot button { justify-content: center; width: 100%; }
    }
</style>
@endpush

@section('content')

    <div class="profil-page">

        <div class="kry-breadcrumb">
            <a href="{{ route('karyawan.dashboard') }}">Dashboard</a> &nbsp;/&nbsp; Profil Saya
        </div>

        <div class="kry-page-head">
            <h1>Profil Saya</h1>
            <p>Perbarui nama, kontak, dan keamanan akun Anda. Email tidak dapat diubah — hubungi administrator bila diperlukan.</p>
        </div>

        <div class="kry-profile-grid">

            {{-- Kartu ringkasan profil --}}
            <aside class="kry-card kry-profile-side">
                <div class="kry-profile-avatar">{{ $karyawanUser['initials'] }}</div>
                <h2>{{ $user->name }}</h2>
                <p class="profil-email">{{ $user->email }}</p>
                <span class="kry-role-badge">{{ $karyawanUser['jabatan'] }}</span>
                <span class="profil-role-badge">
                    <i class="fas fa-user-shield" aria-hidden="true"></i>
                    <span>Role: <strong>{{ $karyawanUser['role'] ?? 'Karyawan' }}</strong></span>
                </span>

                <hr class="profil-side-divider">

                <div class="profil-meta">
                    <span>
                        <i class="fas fa-phone" aria-hidden="true"></i>
                        {{ $user->no_hp ?: 'Belum ada nomor HP' }}
                    </span>
                    <span>
                        <i class="fas fa-location-dot" aria-hidden="true"></i>
                        {{ $user->alamat ?: 'Belum ada alamat' }}
                    </span>
                    <span>
                        <i class="fas fa-calendar" aria-hidden="true"></i>
                        Terdaftar: {{ $user->created_at?->locale('id')->translatedFormat('d F Y') ?? '-' }}
                    </span>
                </div>
            </aside>

            {{-- Kartu informasi akun --}}
            @php
                // Mode edit otomatis terbuka bila ada error validasi pada field profil.
                $profilEditing = $errors->has('name') || $errors->has('no_hp') || $errors->has('alamat');
            @endphp
            <section class="kry-card kry-profile-form">
                <h3><i class="fas fa-user" aria-hidden="true"></i> Informasi Akun</h3>

                <form method="POST" action="{{ route('karyawan.profil.update') }}" id="profilForm">
                    @csrf
                    @method('PUT')

                    <div class="profil-form-grid">

                        <div class="kry-field">
                            <label for="name">Nama Lengkap</label>
                            <input type="text" id="name" name="name" class="kry-input"
                                   value="{{ old('name', $user->name) }}" data-original="{{ $user->name }}"
                                   oninput="this.value=this.value.replace(/[^A-Za-z'\- ]/g,'');"
                                   required maxlength="255" @if (! $profilEditing) readonly @endif>
                            @error('name')
                                <div class="kry-field-error"><i class="fas fa-circle-exclamation"></i> {{ $message }}</div>
                            @enderror
                        </div>

                        <div class="kry-field">
                            <label for="email">Email <small>(tidak dapat diubah)</small></label>
                            <div class="profil-input-lock">
                                <input type="email" id="email" class="kry-input" value="{{ $user->email }}" disabled>
                                <i class="fas fa-lock" aria-hidden="true"></i>
                            </div>
                        </div>

                        <div class="kry-field">
                            <label for="no_hp">Nomor HP <span style="color:#dc2626;">*</span></label>
                            <input type="text" id="no_hp" name="no_hp" class="kry-input"
                                   value="{{ old('no_hp', $user->no_hp) }}" data-original="{{ $user->no_hp }}"
                                   maxlength="20" placeholder="08xx-xxxx-xxxx" required
                                   @if (! $profilEditing) readonly @endif>
                            @error('no_hp')
                                <div class="kry-field-error"><i class="fas fa-circle-exclamation"></i> {{ $message }}</div>
                            @enderror
                        </div>

                        <div class="kry-field">
                            <label for="alamat">Alamat <span style="color:#dc2626;">*</span></label>
                            <textarea id="alamat" name="alamat" class="kry-input" rows="2"
                                      data-original="{{ $user->alamat }}"
                                      maxlength="500" placeholder="Alamat domisili" required
                                      @if (! $profilEditing) readonly @endif>{{ old('alamat', $user->alamat) }}</textarea>
                            @error('alamat')
                                <div class="kry-field-error"><i class="fas fa-circle-exclamation"></i> {{ $message }}</div>
                            @enderror
                        </div>

                    </div>

                    <div class="profil-action-bar">
                        <button type="button" class="profil-btn-outline" id="openPasswordModal"
                                aria-haspopup="dialog" aria-controls="passwordModal">
                            <i class="fas fa-key" aria-hidden="true"></i> Ganti Kata Sandi
                        </button>

                        <div class="profil-action-group">
                            <button type="button" class="profil-btn-outline" id="editProfilBtn"
                                    @if ($profilEditing) hidden @endif>
                                <i class="fas fa-pen" aria-hidden="true"></i> Edit Profil
                            </button>

                            <button type="button" class="profil-btn-outline" id="cancelEditProfilBtn"
                                    @if (! $profilEditing) hidden @endif>
                                <i class="fas fa-xmark" aria-hidden="true"></i> Batal
                            </button>

                            <button type="submit" class="kry-btn-primary" id="saveProfilBtn"
                                    @if (! $profilEditing) hidden @endif>
                                <i class="fas fa-floppy-disk" aria-hidden="true"></i> Simpan Perubahan
                            </button>
                        </div>
                    </div>
                </form>
            </section>
        </div>

        {{-- Modal Ganti Kata Sandi — field tetap dalam form #profilForm
             sehingga name, @csrf, dan @method('PUT') tidak berubah. --}}
        <div class="profil-modal" id="passwordModal" role="dialog" aria-modal="true"
             aria-labelledby="passwordModalTitle" hidden
             @if ($errors->has('current_password') || $errors->has('password') || $errors->has('password_confirmation'))
                 data-open-on-load="1"
             @endif>
            <div class="profil-modal-card">
                <div class="profil-modal-head">
                    <h3 id="passwordModalTitle"><i class="fas fa-lock" aria-hidden="true"></i> Ganti Kata Sandi</h3>
                    <button type="button" class="profil-modal-close" data-close-password
                            aria-label="Tutup modal kata sandi">
                        <i class="fas fa-xmark" aria-hidden="true"></i>
                    </button>
                </div>

                <div class="profil-modal-body">
                    <div class="kry-field">
                        <label for="current_password">Kata Sandi Saat Ini</label>
                        <input type="password" id="current_password" name="current_password" class="kry-input"
                               form="profilForm" autocomplete="current-password" placeholder="Wajib diisi bila mengganti kata sandi">
                        @error('current_password')
                            <div class="kry-field-error"><i class="fas fa-circle-exclamation"></i> {{ $message }}</div>
                        @enderror
                    </div>

                    <div class="kry-field">
                        <label for="password">Kata Sandi Baru</label>
                        <input type="password" id="password" name="password" class="kry-input"
                               form="profilForm" autocomplete="new-password" minlength="8" placeholder="Minimal 8 karakter">
                        @error('password')
                            <div class="kry-field-error"><i class="fas fa-circle-exclamation"></i> {{ $message }}</div>
                        @enderror
                    </div>

                    <div class="kry-field">
                        <label for="password_confirmation">Ulangi Kata Sandi Baru</label>
                        <input type="password" id="password_confirmation" name="password_confirmation" class="kry-input"
                               form="profilForm" autocomplete="new-password" placeholder="Ulangi kata sandi baru">
                    </div>
                </div>

                <div class="profil-modal-foot">
                    <button type="button" class="profil-btn-outline" data-close-password>Batal</button>
                    <button type="submit" class="kry-btn-primary" form="profilForm">
                        <i class="fas fa-floppy-disk" aria-hidden="true"></i> Simpan Kata Sandi
                    </button>
                </div>
            </div>
        </div>

    </div>

    {{-- Hubungkan field modal ke form utama (tanpa form bersarang). --}}
    <script>
        (function () {
            var form = document.getElementById('profilForm');
            if (!form) return;

            var fields = ['name', 'no_hp', 'alamat'].map(function (id) {
                return document.getElementById(id);
            }).filter(Boolean);
            var editBtn = document.getElementById('editProfilBtn');
            var cancelBtn = document.getElementById('cancelEditProfilBtn');
            var saveBtn = document.getElementById('saveProfilBtn');

            if (fields.length === 3 && editBtn && cancelBtn && saveBtn) {
                var isEditing = !editBtn.hidden;

                function setEditing(editing) {
                    isEditing = editing;
                    fields.forEach(function (field) {
                        if (editing) {
                            field.removeAttribute('readonly');
                        } else {
                            field.setAttribute('readonly', 'readonly');
                        }
                    });
                    editBtn.hidden = editing;
                    cancelBtn.hidden = !editing;
                    saveBtn.hidden = !editing;
                }

                editBtn.addEventListener('click', function () {
                    setEditing(true);
                    fields[0].focus();
                });

                cancelBtn.addEventListener('click', function () {
                    fields.forEach(function (field) {
                        field.value = field.getAttribute('data-original') || '';
                    });
                    setEditing(false);
                });

                // Setelah simpan berhasil server me-redirect ke halaman ini
                // dalam mode lihat; sinkronkan juga state sebelum navigasi.
                form.addEventListener('submit', function () {
                    if (isEditing) setEditing(false);
                });
            }
        })();

        (function () {
            var modal = document.getElementById('passwordModal');
            var form = document.getElementById('profilForm');
            if (!modal || !form) return;

            var trigger = document.getElementById('openPasswordModal');
            var lastFocus = null;

            function openModal() {
                lastFocus = document.activeElement;
                modal.hidden = false;
                document.body.classList.add('profil-modal-open');
                var first = document.getElementById('current_password');
                if (first) first.focus();
            }

            function closeModal() {
                modal.hidden = true;
                document.body.classList.remove('profil-modal-open');
                if (lastFocus && typeof lastFocus.focus === 'function') lastFocus.focus();
            }

            if (trigger) {
                trigger.addEventListener('click', openModal);
            }

            modal.querySelectorAll('[data-close-password]').forEach(function (btn) {
                btn.addEventListener('click', closeModal);
            });

            modal.addEventListener('click', function (e) {
                if (e.target === modal) closeModal();
            });

            if (!window.__kryProfilModalKeydown) {
                window.__kryProfilModalKeydown = true;
                document.addEventListener('keydown', function (e) {
                    if (e.key !== 'Escape') return;
                    var m = document.getElementById('passwordModal');
                    if (m && !m.hidden) {
                        m.hidden = true;
                        document.body.classList.remove('profil-modal-open');
                    }
                });
            }

            // Buka otomatis saat reload membawa error validasi kata sandi.
            if (modal.getAttribute('data-open-on-load') === '1') {
                openModal();
            }
        })();
    </script>

@endsection
