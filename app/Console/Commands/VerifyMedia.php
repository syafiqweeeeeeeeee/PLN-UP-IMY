<?php

namespace App\Console\Commands;

use App\Models\Gallery;
use App\Models\News;
use App\Models\Tamu;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Verifikasi berkas media yang dirujuk database.
 *
 * Masalah yang ditangani: setelah database di-import dari server lain,
 * kolom path (news.image, galleries.file_gambar, tamus.dokumen_zip) bisa
 * menunjuk berkas yang tidak ikut tersalin, atau memakai awalan path dari
 * mesin lama ("public/storage/...", "storage/...", "/...") sehingga
 * gambar berita & galeri tampil sebagai gambar rusak / 404.
 *
 * Pemakaian:
 *   php artisan media:verify           # laporan saja
 *   php artisan media:verify --fix     # normalisasi path yang berkasnya ada
 */
class VerifyMedia extends Command
{
    protected $signature = 'media:verify
                            {--fix : Perbaiki path lama (public/, storage/, /) bila berkas hasil normalisasi ditemukan}
                            {--limit=20 : Jumlah baris bermasalah yang dicetak}';

    protected $description = 'Cek gambar berita/galeri & dokumen tamu yang dirujuk database benar-benar ada di storage';

    /** Awalan path lama yang mungkin tertinggal dari mesin/server sebelumnya. */
    private const STRIP_PREFIXES = [
        'storage/app/public/',
        'storage/app/private/documents/',
        'public/storage/',
        'public/',
        'storage/',
    ];

    private int $missing = 0;

    private int $repaired = 0;

    public function handle(): int
    {
        $limit = max(1, (int) $this->option('limit'));
        $fix = (bool) $this->option('fix');

        $this->checkSymlink();

        try {
            $this->checkAll($fix, $limit);
        } catch (\Illuminate\Database\QueryException $e) {
            $this->newLine();
            $this->error('Tidak bisa membaca database: '.$e->getMessage());
            $this->line('Periksa DB_* di .env dan pastikan MySQL berjalan.');

            return self::FAILURE;
        }

        $this->newLine();

        if ($this->missing > 0) {
            $this->error(sprintf('%d berkas dirujuk database tetapi TIDAK ADA di storage.', $this->missing));
            $this->line('Salin folder media dari server lama ke storage/app/public (news/, galeri/) dan');
            $this->line('storage/app/private/documents (dokumen/), lalu jalankan ulang perintah ini.');

            return self::FAILURE;
        }

        $this->info(sprintf('Semua berkas media ditemukan%s.', $this->repaired > 0 ? " ({$this->repaired} path diperbaiki)" : ''));

        return self::SUCCESS;
    }

    private function checkAll(bool $fix, int $limit): void
    {
        $this->checkReferences(
            'Berita (news.image)',
            News::query()->whereNotNull('image')->where('image', '<>', '')->get(['id', 'image']),
            'image',
            'public',
            'news',
            $fix,
            $limit,
        );

        $this->checkReferences(
            'Galeri (galleries.file_gambar)',
            Gallery::query()->whereNotNull('file_gambar')->where('file_gambar', '<>', '')->get(['id', 'file_gambar']),
            'file_gambar',
            'public',
            'galleries',
            $fix,
            $limit,
        );

        $this->checkReferences(
            'Dokumen tamu (tamus.dokumen_zip)',
            Tamu::query()->whereNotNull('dokumen_zip')->where('dokumen_zip', '<>', '')->get(['id', 'dokumen_zip']),
            'dokumen_zip',
            'private',
            'tamus',
            $fix,
            $limit,
        );
    }

    /**
     * public/storage harus berupa symlink ke storage/app/public; tanpa itu
     * URL /storage/... tidak dilayani Nginx (gambar 404 walau berkas ada).
     */
    private function checkSymlink(): void
    {
        $link = public_path('storage');
        $target = storage_path('app/public');

        if (is_link($link)) {
            $resolved = realpath($link);
            if ($resolved !== false && realpath($target) !== false && $resolved === realpath($target)) {
                $this->line('<fg=green>OK</> public/storage -> storage/app/public');

                return;
            }

            $this->warn('PERINGATAN  public/storage menunjuk ke '.($resolved ?: 'path yang tidak ada'));
            $this->line('            Perbaiki: rm -f public/storage && php artisan storage:link');

            return;
        }

        if (is_dir($link)) {
            $this->warn('PERINGATAN  public/storage adalah folder biasa (bukan symlink), mis. hasil salin ZIP dari Windows');
            $this->line('            Perbaiki: rm -rf public/storage && php artisan storage:link');

            return;
        }

        $this->warn('PERINGATAN  public/storage belum ada — gambar berita/galeri tidak akan tampil');
        $this->line('            Perbaiki: php artisan storage:link');
    }

    /**
     * @param  \Illuminate\Support\Collection<int, \Illuminate\Database\Eloquent\Model>  $rows
     */
    private function checkReferences(
        string $label,
        $rows,
        string $column,
        string $disk,
        string $table,
        bool $fix,
        int $limit,
    ): void {
        $this->newLine();
        $this->line("<options=bold>{$label}</> — {$rows->count()} baris");

        if ($rows->isEmpty()) {
            return;
        }

        $storage = Storage::disk($disk);
        $shown = 0;
        $missing = 0;

        foreach ($rows as $row) {
            $raw = (string) $row->getAttribute($column);
            $candidates = $this->candidates($raw);

            $found = null;
            foreach ($candidates as $candidate) {
                if ($storage->exists($candidate)) {
                    $found = $candidate;
                    break;
                }
            }

            if ($found === null) {
                $missing++;
                $this->missing++;

                if ($shown < $limit) {
                    $this->line("  <fg=red>HILANG</> id={$row->getKey()} {$raw}");
                    $shown++;
                }

                continue;
            }

            if ($found === $raw) {
                continue;
            }

            // Path lama (mis. "public/storage/news/x.jpg") tetapi berkasnya
            // ada di lokasi yang benar → rapikan kolomnya.
            if ($fix) {
                DB::table($table)->where('id', $row->getKey())->update([$column => $found]);
                $this->repaired++;
                $this->line("  <fg=yellow>DIPERBAIKI</> id={$row->getKey()} {$raw} -> {$found}");
            } else {
                $this->line("  <fg=yellow>PATH LAMA</> id={$row->getKey()} {$raw} (berkas ada di: {$found})");
            }
        }

        if ($missing === 0) {
            $this->line('  <fg=green>semua berkas ditemukan</>');
        } elseif ($shown < $missing) {
            $this->line('  ... dan '.($missing - $shown).' baris lain');
        }
    }

    /**
     * Kandidat path: nilai asli, lalu versi tanpa awalan path mesin lama.
     *
     * @return array<int, string>
     */
    private function candidates(string $raw): array
    {
        $path = trim(str_replace('\\', '/', $raw));
        $variants = [$path, ltrim($path, '/')];
        $out = [];

        foreach ($variants as $variant) {
            $out[] = $variant;

            foreach (self::STRIP_PREFIXES as $prefix) {
                if (str_starts_with($variant, $prefix)) {
                    $out[] = substr($variant, strlen($prefix));
                }
            }
        }

        return array_values(array_unique(array_filter($out, fn ($v) => $v !== '')));
    }
}
