<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Services\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LoginController extends Controller
{
    /** Maksimal percobaan login per NID+IP sebelum dijeda. */
    private const MAX_ATTEMPTS = 5;

    /** Jeda (detik) setelah batas percobaan terlampaui. */
    private const DECAY_SECONDS = 60;

    /**
     * Pesan generik untuk SEMUA kegagalan kredensial (NID tidak terdaftar
     * maupun password salah) agar keberadaan NID tidak dapat di-enumerasi.
     */
    private const INVALID_CREDENTIALS_MESSAGE = 'NID atau password salah.';

    /**
     * Hash bcrypt dummy (cost 12, selaras driver default) untuk menjalankan
     * verifikasi password saat NID tidak ditemukan / belum punya hash,
     * sehingga waktu respons setara dengan akun yang benar-benar ada.
     */
    private const DUMMY_PASSWORD_HASH = '$2y$12$XNokRuOYozvOaDzg2k15r.VO.Uyky1/wtZoOWKlHEg.QIetBlxO.O';

    public function showLoginForm(): View
    {
        return view('admin.login');
    }

    public function login(LoginRequest $request): RedirectResponse
    {
        $nid = trim((string) $request->input('nid'));
        $password = (string) $request->input('password');

        // Brute-force guard: batasi percobaan per pasangan NID + IP agar
        // password tidak bisa ditebak terus-menerus dari satu sumber.
        $throttleKey = Str::lower($nid) . '|' . $request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, self::MAX_ATTEMPTS)) {
            $seconds = max((int) RateLimiter::availableIn($throttleKey), 1);

            ActivityLogger::log('login_failed', null, [
                'module'      => 'autentikasi',
                'description' => "Percobaan login ditahan (rate limit) untuk NID \"{$nid}\" dari IP {$request->ip()}.",
                'attempted_nid' => $nid,
                'reason' => 'rate_limited',
            ]);

            throw ValidationException::withMessages([
                'nid' => "Terlalu banyak percobaan masuk. Coba lagi dalam {$seconds} detik.",
            ]);
        }

        $user = \App\Models\User::where('nid', $nid)->first();

        // NID tidak ditemukan atau akun belum memiliki hash: tetap jalankan
        // verifikasi terhadap hash dummy agar waktu respons setara dengan
        // pemeriksaan password akun yang ada (mencegah enumerasi NID lewat timing).
        $hash = $user
            ? (string) ($user->getAttributes()['password'] ?? '')
            : '';

        if ($hash === '') {
            password_verify($password, self::DUMMY_PASSWORD_HASH);
            $passwordValid = false;
        } else {
            // passwordMatches() menerima hash bcrypt maupun argon2id, sehingga
            // akun hasil import database dari server lama tetap bisa masuk.
            $passwordValid = $user->passwordMatches($password);
        }

        if (! $user || ! $passwordValid) {
            RateLimiter::hit($throttleKey, self::DECAY_SECONDS);

            ActivityLogger::log('login_failed', $user, [
                'module'      => 'autentikasi',
                'description' => "Percobaan login gagal untuk NID \"{$nid}\" dari IP {$request->ip()} (NID atau password salah).",
                'attempted_nid' => $nid,
                'reason' => 'invalid_credentials',
            ]);

            // Pesan & kolom error disamakan untuk kedua kegagalan agar tidak
            // membedakan NID terdaftar dari yang tidak terdaftar.
            return back()
                ->withInput($request->only('nid'))
                ->withErrors(['nid' => self::INVALID_CREDENTIALS_MESSAGE]);
        }

        // Akun NONAKTIF ditolak SEBELUM sesi dibuat. Pesan generik di kolom
        // NID agar status akun tidak bocor ke penebak password; hit rate-limit
        // tetap dihitung.
        if (! $user->isActive()) {
            RateLimiter::hit($throttleKey, self::DECAY_SECONDS);

            ActivityLogger::log('login_failed', $user, [
                'module'      => 'autentikasi',
                'description' => "Percobaan login ditolak: akun NID \"{$nid}\" tidak aktif (IP {$request->ip()}).",
                'attempted_nid' => $nid,
                'reason' => 'inactive_account',
            ]);

            return back()
                ->withInput($request->only('nid'))
                ->withErrors(['nid' => 'Akun tidak aktif. Hubungi administrator.']);
        }

        // Login berhasil → hitungan percobaan gagal direset.
        RateLimiter::clear($throttleKey);

        Auth::login($user, $request->boolean('remember'));

        // Password sementara (reset oleh admin) → wajib ganti password
        // dulu: alihkan ke halaman pemberitahuan, abaikan URL intended.
        if ($user->must_change_password) {
            $request->session()->regenerate();

            ActivityLogger::log('login', $user, [
                'module'      => 'autentikasi',
                'description' => 'login dengan password sementara — diarahkan untuk mengganti password',
                'subject'     => $user,
            ]);

            return redirect()->route('account.password-notice');
        }

        ActivityLogger::log('login', $user, [
            'module'      => 'autentikasi',
            'description' => $user->usesKaryawanDashboard()
                ? 'melakukan login ke portal karyawan'
                : 'melakukan login ke panel admin',
        ]);

        $request->session()->regenerate();

        // Dashboard tujuan mengikuti pilihan pada Role akun
        // (Tambah/Edit Role → Dashboard Setelah Login).
        $fallback = route($user->dashboardRouteName());

        $intended = $request->session()->pull('url.intended', $fallback);

        return redirect()->to($intended);
    }

    public function logout(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user) {
            ActivityLogger::log('logout', $user, [
                'module'      => 'autentikasi',
                'description' => 'melakukan logout dari panel admin',
                'subject'     => $user,
            ]);
        }

        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }
}
