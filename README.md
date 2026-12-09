# Portal PLTU Indramayu — Sistem Informasi Internal UP PLTU Indramayu

Aplikasi web internal untuk PT PLN Nusantara Power UP PLTU Indramayu berbasis
Laravel. Sistem menyatukan **manajemen konten (CMS)**, **Portal Karyawan**,
**Buku Tamu digital**, dan **tata kelola akses berbasis role (RBAC)** dalam satu
aplikasi — bukan web informasi publik untuk masyarakat umum.

> Repositori sistem mengikuti reposisi pada SRD versi 2.0
> (`SRD_Portal_PLTU_Indramayu.md`): fokus pada kebutuhan internal — informasi karyawan,
> layanan internal, alat kerja, dan operasional front office.

## Fitur Utama

### Landing Page (tanpa login)
- Beranda profil UP PLTU Indramayu 3×330 MW, Tentang Kami (Profil, Sejarah, Visi & Misi, Struktur Organisasi)
- Informasi: Berita, Pengumuman, Galeri (dengan kategori & lightbox), Informasi Standar Pelayanan
- Layanan: FAQ dan **Form Registrasi Tamu** (buku tamu digital — pintu masuk tunggal kunjungan)
- Navbar statis (didefinisikan di `layouts/navbar.blade.php`) + i18n Indonesia/English + dark mode

### Buku Tamu Digital
- Registrasi mandiri oleh tamu: NIK, data instansi, unggah **foto KTP** & **surat permohonan (PDF)**
- Check-in / check-out oleh front office — durasi kunjungan tercatat otomatis
- Konfirmasi kunjungan via WhatsApp (click-to-chat) & email
- Notifikasi tamu baru di lonceng topbar admin (polling live)
- Rekap: filter pencarian/tanggal/status, **export CSV**, dan print
- Dokumen KTP & surat disajikan lewat route terproteksi (tidak bisa diakses publik via `/storage`)

### Portal Karyawan (`/karyawan/dashboard`)
Area internal terpisah dari panel admin, hanya untuk akun ber-role **Karyawan**:
- Login karyawan otomatis diarahkan ke portal (bukan dashboard admin)
- Karyawan diblokir dari `/admin/*` (redirect balik ke portal)
- Tab Informasi: pengumuman & berita internal (view-only, kartu dengan gambar, tanggal, "Baca Selengkapnya")
- Tab Layanan: grid layanan internal (Pengajuan Cuti, Layanan IT, Fasilitas, dll) + detail prosedur — ter-scope hirarki organisasi user
- Tab Link Kerja: tautan alat kerja dari tabel `work_links` (kategori **umum** untuk semua + **khusus** per bidang/sub-bidang) dengan filter tab JavaScript; layout filter menyesuaikan level jabatan
- Profil Saya: edit nama, no HP, alamat, dan ganti password (verifikasi password lama)

### Panel Admin (`/admin/login`)
- Dashboard dengan statistik, quick actions adaptif permission, aktivitas terbaru, & notifikasi
- CRUD Berita, Pengumuman, Galeri (+ publish/unpublish + target publikasi: publik / portal / keduanya)
- Manajemen Data Tamu (check-in/out, export, print, dokumen privat)
- Manajemen Link Kerja (kategori umum & khusus per bidang/sub-bidang)
- Manajemen User (buat akun, toggle aktif/nonaktif, hapus — tanpa pendaftaran mandiri)
- Role & Permission granular per modul (khusus Super Admin)
- Delegasi **Admin Bidang**: pengelola Pengumuman & Link Kerja terbatas pada bidang akunnya
- Log Aktivitas (pencatatan otomatis aksi CRUD & login/logout)
- Pencarian global admin (Ctrl+K) + lupa password via OTP email (rate limit 10x/menit)

## Peran Pengguna

| Peran | Akses |
|---|---|
| Tamu | Form registrasi kunjungan tanpa akun (`/layanan/form-registrasi-tamu`) |
| Karyawan | Portal Karyawan (baca informasi, layanan, link kerja) |
| Admin Bidang | Panel admin terbatas: Pengumuman & Link Kerja bidangnya |
| Super Admin (Sekretariat/Humas) | Panel admin penuh kecuali manajemen user/role |
| Administrator | Akses penuh termasuk User, Role, dan Log Aktivitas |

Matriks lengkap: `docs/matriks-role.md` · Spesifikasi: `SRD_Portal_PLTU_Indramayu.md`

## Teknologi

- Laravel 12 (Blade + Bootstrap 5, tanpa SPA framework)
- MySQL 8, sesi & cache berbasis database
- Font Awesome 6, Feather Icons, CSS/JS statis (tanpa build tool)
- Web server: **Laragon** (Apache 2.4 + PHP 8.3 + MySQL 8) — Docker
  (FrankenPHP + MySQL) tersedia sebagai cadangan

## Instalasi

### Prasyarat
- [Laragon](https://laragon.org/) — Apache & MySQL 8 bisa dinyalakan dari menu Laragon
- PHP 8.3 + Composer (bawaan Laragon, sudah di PATH)
- Git

### Langkah (Laragon — cara utama)

```bash
# 0. Tarik kode terbaru dari repositori kelompok
git pull

# 1. Salin konfigurasi lokal (sudah disetel untuk Laragon, tidak perlu diubah)
cp .env.example .env           # PowerShell: copy .env.example .env

# 2. Dependensi PHP
composer install

# 3. Kunci aplikasi + struktur database + akun awal
php artisan key:generate
php artisan migrate --seed
php artisan storage:link
```

Buka di browser: **http://PLN-UP-IMY.test** — vhost otomatis Laragon
(`etc/apache2/sites-enabled/auto.PLN-UP-IMY.test.conf`, `DocumentRoot`
menunjuk ke folder `public/`). Pastikan Apache & MySQL sudah Start All
dari menu Laragon.

Koneksi database dari aplikasi pengelola (HeidiSQL/DBeaver): host
`127.0.0.1`, port **3306** (MySQL Laragon), user `root`, password kosong,
database `pln_up_imy` (testing: `pln_up_imy_testing`).

### Alternatif: Docker (development)

`docker-compose.yml` adalah lingkungan **development** (bind mount kode, port
DB & phpMyAdmin terbuka, bukan untuk produksi). `Dockerfile` memakai target
`development` di sini, sehingga PHPUnit/Faker tetap tersedia:

```bash
docker compose up -d --build
docker compose exec app php artisan key:generate
docker compose exec app php artisan migrate --seed
docker compose exec app php artisan storage:link
# buka http://localhost:8000
```

> `docker-compose.yml` menimpa `DB_HOST`, `DB_PORT`, `DB_DATABASE`,
> `DB_USERNAME`, dan `DB_PASSWORD` lewat blok `environment`, sehingga
> `.env` yang menunjuk Laragon tidak perlu diubah saat memakai Docker.
> Untuk test di container:
> `docker compose exec -e DB_DATABASE=pln_up_imy_testing app php artisan test`.

### Container Produksi (Coolify / on-premises)

Produksi memakai target image `production` (non-root, tanpa dev dependency,
opcache, healthcheck `/up`, log ke stderr) dan `docker-compose.prod.yml`
(tanpa port publik, MySQL privat, volume persisten).

```bash
# isi APP_KEY, APP_URL, DB_*, DB_ROOT_PASSWORD, RUN_MIGRATIONS di .env
# (jangan commit .env), lalu:
docker compose -f docker-compose.prod.yml build
docker compose -f docker-compose.prod.yml up -d
# port tidak di-publish ke host, jadi health check dijalankan dari dalam container
docker compose -f docker-compose.prod.yml exec app curl -fsS http://127.0.0.1:8000/up
```

Port internal **8000**, health path **`/up`**, dan volume persisten
`/app/storage/app`. Prosedur lengkap, daftar environment variable, checklist
verifikasi, rollback, dan langkah yang butuh persetujuan manusia ada di
[`docs/deployment-coolify.md`](docs/deployment-coolify.md).

> Jangan deploy dari working tree yang kotor atau langsung ke `main`;
ikuti alur `feature/*` → `develop` → `main` di dokumen tersebut.

### Server Ubuntu native (Nginx + PHP-FPM 8.5)

Untuk PC/server Ubuntu tanpa Docker, konfigurasi siap pakai ada di folder
[`deploy/`](deploy/): vhost Nginx, override `php.ini` (upload 10 MB, OPcache,
GD+WebP), template `.env` produksi, skrip `import-db.sh` (import database +
media tanpa konflik), skrip `preflight.sh`, dan langkah lengkap di
[`deploy/README-ubuntu-server.md`](deploy/README-ubuntu-server.md).

```bash
cd /var/www/portal
sudo bash deploy/install.sh --domain=portal.domain.go.id   # pasang + verifikasi
```

Atau jalankan langkah manual di runbook, lalu:

```bash
bash deploy/preflight.sh   # semua pemeriksaan wajib harus lolos
```

### Akun Default

`AdminUserSeeder` + `KaryawanUserSeeder` (dipanggil otomatis oleh
`DatabaseSeeder`) membuat akun awal agar fresh install selalu bisa login.
Di `APP_ENV=production`, akun contoh di bawah **tidak** dibuat: server hanya
mendapat akun Administrator (installer memakai jalur ini).

| Akun | Email | Password | Keterangan |
|---|---|---|---|
| Administrator | `admin@example.com` | `password123` | login admin `/admin/login` |
| Admin Bidang Operasi | `admin.operasi@example.com` | `password123` | contoh delegasi Admin Bidang |
| Admin Bidang Pemeliharaan | `admin.pemeliharaan@example.com` | `password123` | contoh delegasi Admin Bidang |
| Karyawan | `opaladzmii@gmail.com` | `karyawan123` | login portal `/karyawan/dashboard` |
| Test User | `test@example.com` | `password123` | user biasa (tanpa role admin) |

`WorkLinkSeeder` juga mengisi 10 link kerja awal (5 kategori umum + 5 khusus
sub-bidang Operasi) untuk Portal Karyawan.

> **Wajib di produksi:** override lewat `.env` sebelum `migrate --seed`:
>
> ```env
> ADMIN_EMAIL=email-anda@domain.com
> ADMIN_PASSWORD=password-yang-kuat
> ```

### Variabel Lingkungan Penting

| Key | Fungsi |
|---|---|
| `DB_*` | Koneksi MySQL |
| `ADMIN_EMAIL` / `ADMIN_PASSWORD` | Akun Administrator awal (seeder) |
| `MAIL_*` | Notifikasi OTP lupa password (opsional) |

## Testing

```bash
php artisan test
```

Seluruh 537 test harus lulus. Test memakai database terpisah sesuai `phpunit.xml`.

## Struktur Penting

```
app/
├── Http/Controllers/Admin/    # CRUD admin (News, Announcement, Gallery,
│                              #   User, Role, Tamu, WorkLink, ActivityLog)
├── Http/Controllers/Auth/     # Login + lupa password OTP
├── Http/Controllers/Karyawan/ # Portal Karyawan (dashboard, informasi, layanan, link, profil)
├── Http/Controllers/          # TamuController + TamuDocumentController (buku tamu publik & dokumen privat)
├── Http/Middleware/           # permission:, role.scope:, admin.access, karyawan.access, must.password
├── Models/                    # News, Announcement, Role, Permission, Tamu,
│                              #   WorkLink, Department, ActivityLog, ...
└── Services/
    ├── PortalContentService.php  # Data portal karyawan (layanan internal & link kerja + scope hirarki)
    ├── ActivityLogger.php        # Pencatat log aktivitas otomatis
    └── NotificationService.php   # Notifikasi tamu baru
resources/views/
├── layouts/                   # app (publik), admin, karyawan, navbar, footer
├── admin/                     # halaman dashboard admin
├── karyawan/                  # halaman portal karyawan
├── informasi|tentang_kami/    # halaman landing page
└── layanan/                   # FAQ + form-registrasi-tamu
database/seeders/              # PermissionSeeder, AdminUserSeeder,
                               #   KaryawanUserSeeder, WorkLinkSeeder
```

## Dokumentasi Tambahan

- `SRD_Portal_PLTU_Indramayu.md` — Software Requirement Document (versi 2.0, reposisi internal)
- `docs/matriks-role.md` — matriks role × permission & keputusan RBAC
- `deploy/README-ubuntu-server.md` — deploy Nginx + PHP-FPM 8.5 di Ubuntu
- `docs/deployment-coolify.md` — deploy container produksi (Coolify)
