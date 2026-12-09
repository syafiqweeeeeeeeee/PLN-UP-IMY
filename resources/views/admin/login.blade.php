@extends('layouts.app')

@section('title', 'Login Admin — Portal PLTU Indramayu')

@push('styles')
<style>
    /* ============================================================
       LOGIN — Minimalis
       Prinsip: latar polos, kartu putih border-tipis, input flat,
       satu warna aksen (--pln-blue), hierarki lewat tipografi.
       ============================================================ */
    .login-page {
        /* Navbar memakai .fixed-top (di luar alur dokumen) — beri ruang
           setinggi navbar agar kartu tidak tertutup saat discroll.
           `scroll-margin` menjaga posisi tengah saat browser scroll anchoring. */
        min-height: calc(100vh - 120px);
        padding: calc(72px + 2rem) 1rem 2rem;
        display: flex;
        align-items: center;
        justify-content: center;
        background: #f6f7f9;
    }

    .login-card {
        width: 100%;
        max-width: 380px;
        background: #fff;
        border: 1px solid #eceef1;
        border-radius: 14px;
        box-shadow: 0 1px 2px rgba(16, 24, 40, 0.04), 0 8px 24px rgba(16, 24, 40, 0.04);
        padding: 2.4rem 2.2rem 2rem;
    }

    /* ---- Header: logo brand + judul ---- */
    .login-header {
        text-align: center;
        margin-bottom: 2rem;
    }

    /* Logo brand di atas judul. Aset logo-pln.png berbentuk banner lebar
       (ruang kosong putih di kanan tanda PLN), jadi dibingkai kotak dan
       dipotong lewat overflow agar tanda PLN tampil simetris di tengah. */
    .login-brand {
        display: block;
        width: 56px;
        height: 56px;
        margin: 0 auto 0.9rem;
        overflow: hidden;
        border-radius: 6px;
    }

    .login-brand img {
        display: block;
        height: 100%;
        width: auto;
        max-width: none;
        -webkit-user-drag: none;
        user-select: none;
    }

    .login-header h2 {
        margin: 0 0 0.35rem;
        font-size: 1.3rem;
        font-weight: 700;
        letter-spacing: -0.01em;
        color: #111827;
    }

    .login-header p {
        margin: 0;
        font-size: 0.85rem;
        color: #6b7280;
    }

    /* ---- Label & input flat ---- */
    .form-label {
        font-weight: 600;
        font-size: 0.78rem;
        color: #374151;
        margin-bottom: 0.4rem;
        display: block;
    }

    .form-control-pln {
        width: 100%;
        border: 1px solid #e5e7eb;
        border-radius: 8px;
        padding: 0.68rem 0.9rem;
        font-size: 0.9rem;
        background: #fff;
        color: #111827;
        transition: border-color 0.15s ease, box-shadow 0.15s ease;
    }

    .form-control-pln::placeholder { color: #b0b7c3; }

    .form-control-pln:focus {
        border-color: var(--pln-blue);
        box-shadow: 0 0 0 3px rgba(0, 143, 168, 0.1);
        outline: none;
    }


    .field-wrap { margin-bottom: 0.25rem; }

    .field-wrap + .field-wrap,
    .field-wrap + div { margin-top: 1.1rem; }

    .input-has-toggle { position: relative; }

    .input-has-toggle .form-control-pln { padding-right: 2.7rem; }

    .password-toggle {
        position: absolute;
        right: 0.6rem;
        top: 50%;
        transform: translateY(-50%);
        background: none;
        border: none;
        color: #b0b7c3;
        cursor: pointer;
        padding: 0.25rem;
        transition: color 0.15s ease;
        display: flex;
        align-items: center;
        justify-content: center;
    }

    .password-toggle:hover { color: var(--pln-blue); }

    /* ---- Alert minimal: tinted background, tanpa border tebal ---- */
    .alert-pln-error {
        border-radius: 8px;
        padding: 0.65rem 0.9rem;
        font-size: 0.8rem;
        line-height: 1.5;
        margin-bottom: 1.4rem;
        display: flex;
        align-items: flex-start;
        gap: 0.5rem;
        background: #fef2f2;
        color: #b91c1c;
    }

    .field-error {
        font-size: 0.76rem;
        color: #dc2626;
        margin-top: 0.35rem;
        display: flex;
        align-items: center;
        gap: 0.3rem;
    }

    /* ---- Tombol utama: solid, tanpa gradien ---- */
    .btn-login-pln {
        width: 100%;
        background: var(--pln-blue);
        color: #fff;
        border: none;
        border-radius: 8px;
        padding: 0.75rem;
        font-weight: 600;
        font-size: 0.9rem;
        letter-spacing: 0.01em;
        transition: background 0.15s ease, transform 0.1s ease;
        margin-top: 1.4rem;
        display: flex;
        align-items: center;
        justify-content: center;
    }

    .btn-login-pln:hover {
        background: #007a90;
        color: #fff;
    }

    .btn-login-pln:active { transform: translateY(1px); }

    .btn-login-pln:disabled {
        opacity: 0.65;
        cursor: not-allowed;
    }

    /* ---- Footer: sunyi, tanpa garis ---- */
    .login-footer {
        text-align: center;
        margin-top: 1.75rem;
        font-size: 0.72rem;
        color: #b0b7c3;
    }

    /* Responsive */
    @media (max-width: 480px) {
        .login-card { padding: 2rem 1.5rem 1.6rem; }
        .login-header h2 { font-size: 1.15rem; }
    }
</style>
@endpush

@section('content')
<div class="login-page">

    {{-- ============================================================
         KARTU 1: FORM LOGIN
         ============================================================ --}}
    <div class="login-card" id="loginCard">
        {{-- Header --}}
        <div class="login-header">
            <span class="login-brand">
                <img
                    src="{{ asset('assets/images/logo-pln.png') }}"
                    alt="Portal PLTU Indramayu · PLN Nusantara Power"
                    width="640" height="129"
                    decoding="async">
            </span>
            <h2>Selamat Datang</h2>
            <p>Silakan masuk ke panel yang tersedia</p>
        </div>

        {{-- Error alert (server-side) --}}
        @if ($errors->any())
        <div class="alert-pln-error">
            <i class="fas fa-circle-exclamation"></i>
            <span>{{ $errors->first() }}</span>
        </div>
        @endif

        {{-- Form --}}
        <form method="POST" action="{{ route('login') }}">
            @csrf

            {{-- Email --}}
            <div class="field-wrap">
                <label for="email" class="form-label">Email</label>
                <input
                    id="email"
                    type="email"
                    class="form-control-pln"
                    name="email"
                    value="{{ old('email') }}"
                    required
                    autocomplete="email"
                    placeholder="nama@contoh.com">
                @error('email')
                <div class="field-error">
                    <i class="fas fa-exclamation-circle"></i> {{ $message }}
                </div>
                @enderror
            </div>

            {{-- Password --}}
            <div class="field-wrap" style="margin-top: 1.1rem;">
                <label for="password" class="form-label">Password</label>
                <div class="input-has-toggle">
                    <input
                        id="password"
                        type="password"
                        class="form-control-pln"
                        name="password"
                        required
                        autocomplete="current-password"
                        placeholder="Masukkan password">
                    <button type="button" class="password-toggle" onclick="togglePassword()" tabindex="-1" aria-label="Tampilkan/sembunyikan password">
                        <i class="fas fa-eye-slash" id="toggleIcon"></i>
                    </button>
                </div>
                @error('password')
                <div class="field-error">
                    <i class="fas fa-exclamation-circle"></i> {{ $message }}
                </div>
                @enderror
            </div>

            {{-- Submit --}}
            <button type="submit" class="btn-login-pln">Masuk</button>
        </form>

        {{-- Footer --}}
        <div class="login-footer">
            PLN Nusantara Power UP Indramayu 2027
        </div>
    </div>

</div>
@endsection

@push('scripts')
<script>
    function togglePassword() {
        var field = document.getElementById('password');
        var icon = document.getElementById('toggleIcon');
        // Konvensi: password tersembunyi = eye-slash, terlihat = eye
        if (field.type === 'password') {
            field.type = 'text';
            icon.classList.remove('fa-eye-slash');
            icon.classList.add('fa-eye');
        } else {
            field.type = 'password';
            icon.classList.remove('fa-eye');
            icon.classList.add('fa-eye-slash');
        }
    }
</script>
@endpush
