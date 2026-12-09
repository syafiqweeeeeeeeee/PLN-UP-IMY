<?php

namespace App\Console\Commands;

use App\Models\Role;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Route;

/**
 * Audit akun: memastikan setiap akun benar-benar bisa login dan
 * diarahkan ke dashboard yang route-nya ada.
 *
 * Dipakai setelah fresh install (akun seeder) maupun setelah import
 * database dari server lain, karena penyebab "tidak bisa login" sering
 * bukan password salah:
 *  - hash password kosong (akun lama hasil seeder ber-ADMIN_PASSWORD kosong),
 *  - hash memakai algoritma lain (argon2id dari server lama),
 *  - penanda must_change_password,
 *  - role_id yang menunjuk role yang tidak ikut ter-import.
 *
 * Pemakaian:
 *   php artisan users:audit
 *   php artisan users:audit --email=admin@domain --password=rahasia
 */
class AuditUsers extends Command
{
    protected $signature = 'users:audit
                            {--email= : Uji kredensial akun ini}
                            {--password= : Password untuk --email}
                            {--limit=10 : Jumlah baris per daftar}';

    protected $description = 'Cek akun bisa login: hash password, must_change_password, role, dan dashboard tujuan';

    private int $fatal = 0;

    public function handle(): int
    {
        $limit = max(1, (int) $this->option('limit'));

        try {
            $users = User::query()->get(['id', 'name', 'email', 'password', 'role', 'role_id', 'must_change_password']);
            $roleNames = Role::query()->pluck('name', 'id');
        } catch (\Illuminate\Database\QueryException $e) {
            $this->error('Tidak bisa membaca database: '.$e->getMessage());
            $this->line('Periksa DB_* di .env dan pastikan MySQL berjalan.');

            return self::FAILURE;
        }

        if ($users->isEmpty()) {
            $this->error('Tidak ada akun di tabel users.');
            $this->line('Fresh install: isi ADMIN_PASSWORD di .env lalu jalankan `php artisan db:seed --force`.');
            $this->line('Import database: pastikan tabel users ikut ter-import.');

            return self::FAILURE;
        }

        $this->line(sprintf('<options=bold>%d akun</> di tabel users', $users->count()));

        $algorithms = [];
        $unusable = [];
        $mustChange = [];
        $roleIssues = [];

        foreach ($users as $user) {
            $hash = (string) ($user->getAttributes()['password'] ?? '');
            $algo = $hash === '' ? 'kosong' : (password_get_info($hash)['algoName'] ?? 'unknown');

            $algorithms[$algo] = ($algorithms[$algo] ?? 0) + 1;

            if ($hash === '' || $algo === 'unknown') {
                $unusable[] = $user;
            }

            if ($user->must_change_password) {
                $mustChange[] = $user;
            }

            if ($user->role_id && ! isset($roleNames[$user->role_id])) {
                $roleIssues[] = [$user, 'role_id='.$user->role_id.' tidak ada di tabel roles'];
            }

            if (! $user->role_id && ! $user->role && $user->roles()->count() === 0) {
                $roleIssues[] = [$user, 'tanpa role — menu & permission bisa kosong'];
            }
        }

        $this->line('Algoritma hash: '.$this->formatCounts($algorithms));

        if ($unusable !== []) {
            $this->newLine();
            $this->error(sprintf('%d akun punya hash password kosong/rusak — TIDAK bisa login:', count($unusable)));
            $this->printUsers($unusable, $limit);
            $this->line('Perbaiki passwordnya (contoh ada di deploy/README-ubuntu-server.md bagian 13).');
            $this->fatal++;
        }

        if ($mustChange !== []) {
            $this->newLine();
            $this->warn(sprintf('%d akun wajib ganti password saat login pertama (bukan kegagalan login):', count($mustChange)));
            $this->printUsers($mustChange, $limit);
        }

        if ($roleIssues !== []) {
            $this->newLine();
            $this->warn(sprintf('%d akun punya masalah role (login tetap bisa, tetapi menu/akses terbatas):', count($roleIssues)));
            foreach (array_slice($roleIssues, 0, $limit) as [$user, $issue]) {
                $this->line(sprintf('  id=%s %s — %s', $user->getKey(), $user->email, $issue));
            }
        }

        $email = $this->option('email');

        if ($email !== null && $email !== '') {
            $this->newLine();
            $this->line("<options=bold>Uji kredensial {$email}</>");

            $user = $users->firstWhere('email', $email);

            if ($user === null) {
                $this->error('  akun tidak ditemukan di tabel users.');
                $this->fatal++;

                return $this->result();
            }

            $password = $this->option('password');

            if ($password === null) {
                $this->line('  password: (tidak diuji — tambahkan --password=... untuk mencoba)');
            } elseif ($user->passwordMatches((string) $password)) {
                $this->line('  password: <fg=green>COCOK</>');
            } else {
                $this->line('  password: <fg=red>TIDAK COCOK</>');
                $this->fatal++;
            }

            $this->line('  hash: '.((string) (password_get_info((string) $user->getAttributes()['password'])['algoName'] ?? 'unknown')));
            $this->line('  must_change_password: '.($user->must_change_password ? 'ya' : 'tidak'));

            $dashboard = $user->dashboardRouteName();
            $this->line('  dashboard: '.$dashboard.(Route::has($dashboard) ? '' : ' <fg=red>(route tidak ada)</>'));

            if (! Route::has($dashboard)) {
                $this->fatal++;
            }
        }

        return $this->result();
    }

    /**
     * @param  array<string, int>  $counts
     */
    private function formatCounts(array $counts): string
    {
        $parts = [];

        foreach ($counts as $label => $count) {
            $parts[] = "{$label}={$count}";
        }

        return implode(', ', $parts);
    }

    /**
     * @param  array<int, User>  $users
     */
    private function printUsers(array $users, int $limit): void
    {
        foreach (array_slice($users, 0, $limit) as $user) {
            $this->line(sprintf('  id=%s %s', $user->getKey(), $user->email));
        }

        if (count($users) > $limit) {
            $this->line('  ... dan '.(count($users) - $limit).' akun lain');
        }
    }

    private function result(): int
    {
        $this->newLine();

        if ($this->fatal > 0) {
            $this->error('Ada masalah yang bisa membuat akun gagal login / tidak bisa dipakai.');

            return self::FAILURE;
        }

        $this->info('Semua akun punya hash password yang bisa dipakai login.');

        return self::SUCCESS;
    }
}
