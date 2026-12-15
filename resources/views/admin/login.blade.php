@extends('layouts.app')

@section('title', 'Login Admin — Portal PLTU Indramayu')

@push('styles')
<style>
    /* ============================================================
       LOGIN — Minimalis, login memakai NID + password
       Memakai token theme.css agar ikut tema terang/gelap.
       ============================================================ */
    .login-page {
        box-sizing: border-box;
        min-height: 100vh;
        padding: calc(76px + 2.5rem) 1.25rem 3rem;
        display: flex;
        align-items: center;
        justify-content: center;
        background:
            radial-gradient(circle at 15% 15%, var(--accent-soft), transparent 45%),
            radial-gradient(circle at 85% 85%, var(--accent-soft), transparent 45%),
            var(--bg-body);
    }

    .login-card {
        width: 100%;
        max-width: 400px;
        background: var(--bg-card);
        border: 1px solid var(--line);
        border-radius: 16px;
        box-shadow: var(--shadow-card);
        padding: 2.4rem 2.2rem 1.8rem;
        color: var(--ink-body);
    }

    .login-header {
        text-align: center;
        margin-bottom: 1.9rem;
    }

    .login-logo {
        height: 44px;
        width: auto;
        margin-bottom: 0.85rem;
        display: inline-block;
    }

    .login-overline {
        font-size: 0.68rem;
        font-weight: 700;
        letter-spacing: 0.12em;
        text-transform: uppercase;
        color: var(--ink-faint);
        margin-bottom: 0.5rem;
    }

    .login-header h2 {
        margin: 0 0 0.35rem;
        font-size: 1.35rem;
        font-weight: 700;
        letter-spacing: -0.01em;
        color: var(--ink-heading);
    }

    .login-header p {
        margin: 0;
        font-size: 0.85rem;
        line-height: 1.5;
        color: var(--ink-muted);
    }

    .form-label {
        font-weight: 600;
        font-size: 0.78rem;
        color: var(--ink-body);
        margin-bottom: 0.4rem;
        display: block;
    }

    .form-control-pln {
        width: 100%;
        box-sizing: border-box;
        border: 1px solid var(--input-border);
        border-radius: 9px;
        padding: 0.7rem 0.9rem;
        font-size: 0.9rem;
        background: var(--input-bg);
        color: var(--input-color);
        transition: border-color 0.15s ease, box-shadow 0.15s ease;
    }

    .form-control-pln::placeholder { color: var(--input-placeholder); }

    .form-control-pln:focus {
        border-color: var(--accent);
        box-shadow: 0 0 0 3px var(--focus-ring);
        outline: none;
    }

    .form-control-pln.is-invalid {
        border-color: #dc2626;
    }

    .form-control-pln.is-invalid:focus {
        border-color: #dc2626;
        box-shadow: 0 0 0 3px rgba(220, 38, 38, 0.15);
    }

    .field-wrap + .field-wrap { margin-top: 1.05rem; }

    .input-has-toggle { position: relative; }

    .input-has-toggle .form-control-pln { padding-right: 2.8rem; }

    .password-toggle {
        position: absolute;
        right: 0.45rem;
        top: 50%;
        transform: translateY(-50%);
        width: 32px;
        height: 32px;
        border: none;
        border-radius: 7px;
        background: transparent;
        color: var(--ink-faint);
        cursor: pointer;
        transition: color 0.15s ease, background 0.15s ease;
        display: flex;
        align-items: center;
        justify-content: center;
    }

    .password-toggle:hover {
        color: var(--accent);
        background: var(--accent-soft);
    }

    .field-error {
        font-size: 0.76rem;
        color: #dc2626;
        margin-top: 0.4rem;
        display: flex;
        align-items: flex-start;
        gap: 0.35rem;
        line-height: 1.4;
    }

    .field-error i { margin-top: 0.15rem; }

    .btn-login-pln {
        width: 100%;
        background: var(--pln-blue);
        color: var(--ink-on-brand);
        border: none;
        border-radius: 9px;
        padding: 0.78rem;
        font-weight: 600;
        font-size: 0.9rem;
        letter-spacing: 0.01em;
        transition: background 0.15s ease, transform 0.1s ease, box-shadow 0.15s ease;
        margin-top: 1.5rem;
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 0.5rem;
    }

    .btn-login-pln:hover {
        background: var(--pln-blue-dark);
        color: var(--ink-on-brand);
        box-shadow: 0 6px 16px rgba(0, 0, 0, 0.12);
    }

    .btn-login-pln:active { transform: translateY(1px); }

    .btn-login-pln:focus-visible {
        outline: none;
        box-shadow: 0 0 0 3px var(--focus-ring);
    }

    .btn-login-pln:disabled {
        opacity: 0.65;
        cursor: not-allowed;
    }

    .login-footer {
        text-align: center;
        margin-top: 1.5rem;
        padding-top: 1.1rem;
        border-top: 1px solid var(--line-soft);
        font-size: 0.72rem;
        color: var(--ink-faint);
    }

    @media (max-width: 480px) {
        .login-page { padding: calc(76px + 1.5rem) 1rem 2rem; }
        .login-card { padding: 2rem 1.4rem 1.5rem; border-radius: 14px; }
        .login-header h2 { font-size: 1.2rem; }
    }
</style>
@endpush

@section('content')
<div class="login-page">
    <div class="login-card" id="loginCard">
        <div class="login-header">
            <img src="{{ asset('assets/images/logo-pln1.png') }}" alt="PLN Nusantara Power" class="login-logo">
            <div class="login-overline">Portal PLTU Indramayu · PLN Nusantara Power</div>
            <h2>Selamat Datang</h2>
            <p>Silakan masuk menggunakan NID dan password Anda</p>
        </div>

        <form method="POST" action="{{ route('login') }}">
            @csrf

            {{-- NID --}}
            <div class="field-wrap">
                <label for="nid" class="form-label">Masukan NID anda</label>
                <input
                    id="nid"
                    type="text"
                    class="form-control-pln @error('nid') is-invalid @enderror"
                    name="nid"
                    value="{{ old('nid') }}"
                    required
                    maxlength="30"
                    autocomplete="username"
                    inputmode="text"
                    placeholder="Masukkan NID">
                @error('nid')
                <div class="field-error">
                    <i class="fas fa-circle-exclamation"></i>
                    <span>{{ $message }}</span>
                </div>
                @enderror
            </div>

            {{-- Password --}}
            <div class="field-wrap">
                <label for="password" class="form-label">Password</label>
                <div class="input-has-toggle">
                    <input
                        id="password"
                        type="password"
                        class="form-control-pln @error('password') is-invalid @enderror"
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
                    <i class="fas fa-circle-exclamation"></i>
                    <span>{{ $message }}</span>
                </div>
                @enderror
            </div>

            <button type="submit" class="btn-login-pln">
                <i class="fas fa-right-to-bracket"></i>
                Masuk
            </button>
        </form>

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
