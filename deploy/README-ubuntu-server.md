# Deploy Portal PLTU Indramayu — Ubuntu + Nginx + PHP-FPM 8.5

Panduan memindahkan folder proyek ini ke PC/server Ubuntu yang menjalankan
**Nginx** dan **PHP 8.5 FPM/CLI**, sampai tidak ada error saat dibuka
pengguna.

File pendukung di folder ini:

| Berkas | Dipasang ke |
| --- | --- |
| `deploy/nginx/portal-pltu.conf` | `/etc/nginx/sites-available/portal-pltu` |
| `deploy/php/99-portal.ini` | `/etc/php/8.5/fpm/conf.d/99-portal.ini` |
| `deploy/env.production.example` | `.env` di server (salin, isi, jangan commit) |
| `deploy/import-db.sh` | import database + media dari server lama (bagian 12) |
| `deploy/preflight.sh` | dijalankan dari root proyek setelah deploy |

Target yang diuji: Ubuntu 22.04/24.04, Nginx 1.18+, MySQL 8, PHP 8.5
(`php8.5-fpm`). Aplikasi sendiri hanya butuh **PHP `^8.2`** (`composer.json`)
dan Laravel 12.69, jadi PHP 8.4 juga sah bila paket 8.5 belum tersedia.

---

## Cara tercepat (satu perintah)

Di server, setelah kode ada di `/var/www/portal` dan DNS domain mengarah ke
server:

```bash
cd /var/www/portal
sudo bash deploy/install.sh --domain=portal.domain.go.id
# sudah punya DNS + ingin HTTPS sekaligus:
sudo bash deploy/install.sh --domain=portal.domain.go.id --tls
```

Installer mengerjakan seluruh langkah 1-10 di bawah secara idempoten:
memasang paket & PHP (termasuk PPA bila PHP >= 8.2 belum ada), membuat
database + user MySQL, menulis `.env` (APP_KEY, APP_URL, DB, ADMIN_EMAIL,
ADMIN_PASSWORD acak), `composer install --no-dev`, migrasi, seed **akun admin
saja** (akun contoh tidak dibuat di production), `public/storage`, vhost
Nginx + php.ini sesuai versi PHP yang terdeteksi, lalu **preflight**.

Password admin acak dicetak sekali di akhir dan tersimpan di `.env`. Opsi
lain (`--admin-email`, `--admin-password`, `--db-name`, `--db-user`,
`--php=8.4`, `--skip-apt`, `--no-preflight`) ada di `sudo bash deploy/install.sh --help`.

Database **tidak pernah dihapus**. Menjalankan ulang installer aman: `.env`
lama dicadangkan dan nilai yang sudah terisi tidak ditimpa.

---

## 0. Yang TIDAK perlu di server ini

- `npm`/Vite — CSS & JS statis di `public/`, tidak ada build asset.
- Queue worker — tidak ada job yang di-dispatch (`QUEUE_CONNECTION=sync`).
- Cron scheduler — `routes/console.php` belum punya jadwal.
- Redis — sesi & cache memakai database MySQL.
- Apache — jangan pasang `libapache2-mod-php`; Nginx + FPM saja.

---

## 1. Paket sistem

```bash
sudo apt update && sudo apt upgrade -y
sudo apt install -y nginx mysql-server composer unzip git curl \
    certbot python3-certbot-nginx ufw

# PHP 8.5 ada di PPA ondrej (repo resmi Ubuntu baru sampai 8.3).
sudo add-apt-repository -y ppa:ondrej/php
sudo apt update
sudo apt install -y \
    php8.5-fpm php8.5-cli php8.5-mysql php8.5-mbstring php8.5-xml \
    php8.5-curl php8.5-zip php8.5-gd php8.5-intl php8.5-bcmath php8.5-opcache
```

Cek: `php -v` harus 8.5.x, `php -m | grep -E 'gd|mbstring|pdo_mysql|zip'` tidak
boleh kosong.

> **GD wajib mendukung WebP** karena `php artisan assets:optimize` membuat
> varian `.webp`. Cek: `php -r 'var_dump(gd_info()["WebP Support"]);'` → `true`.

---

## 2. Database MySQL

```bash
sudo mysql
```

```sql
CREATE DATABASE pln_up_imy CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'portal'@'localhost' IDENTIFIED BY 'GANTI_PASSWORD_KUAT';
GRANT ALL PRIVILEGES ON pln_up_imy.* TO 'portal'@'localhost';
FLUSH PRIVILEGES;
```

Jangan pakai user `root` di `.env`. Kolom `sessions.payload` butuh `utf8mb4`
(karakter nama/keperluan tamu berisi teks bebas).

---

## 3. Salin kode

Dari PC pengembangan (PowerShell ada Git Bash; gunakan `rsync` lewat WSL/Git Bash):

```bash
rsync -av --delete \
  --exclude '.git' --exclude 'vendor' --exclude 'node_modules' \
  --exclude '.env' --exclude 'public/storage' \
  --exclude 'storage/app/private/documents' --exclude 'storage/logs/*.log' \
  ./ user@IP-SERVER:/var/www/portal/
```

Atau `git clone` di server lalu `git checkout` commit yang mau dipakai.
Jangan menyalin `vendor/` dari Windows: jalankan `composer install` di server.

`.env`, `vendor/`, `public/storage`, dan isi `storage/` memang tidak ikut —
semua dibuat ulang di langkah berikut.

Kalau menyalin lewat ZIP (bukan `rsync`), `vendor/` dan symlink
`public/storage` dari Windows ikut terbawa dan rusak di Linux. Hapus dulu:

```bash
cd /var/www/portal
rm -rf vendor public/storage bootstrap/cache/*.php
```

---

## 4. Konfigurasi `.env`

```bash
cd /var/www/portal
cp deploy/env.production.example .env
nano .env        # isi APP_URL, DB_*, MAIL_*, ADMIN_*
sudo chown www-data:www-data .env
sudo chmod 640 .env
sudo -u www-data php artisan key:generate
```

Nilai yang **wajib** benar:

| Kunci | Nilai | Akibat kalau salah |
| --- | --- | --- |
| `APP_ENV` | `production` | halaman error detail terbuka |
| `APP_DEBUG` | `false` | stack trace & query terbuka ke publik |
| `APP_URL` | `https://domain-kamu` persis | redirect login ke host lain → balik ke login |
| `SESSION_DRIVER` | `database` | sesi hilang → login loop |
| `SESSION_DOMAIN` | kosong / `null` | cookie tidak terkirim |
| `SESSION_SECURE_COOKIE` | dikosongkan (otomatis) | `true` di http → cookie dibuang |
| `CACHE_STORE` | `database` | rate-limit login error 500 |
| `MAIL_MAILER` | `smtp` + kredensial | OTP lupa password tidak terkirim |
| `ADMIN_PASSWORD` | password kuat | akun admin default |

---

## 5. Dependensi PHP

```bash
cd /var/www/portal
composer install --no-dev --optimize-autoloader --no-interaction
```

`--no-dev` penting: `fruitcake/laravel-debugbar` dan PHPUnit tidak dipasang di
server produksi.

Kalau composer berhenti karena package belum mendukung PHP 8.5, jangan paksa
dengan `--ignore-platform-req`. Pilih salah satu: perbarui package
(`composer update --no-dev`) atau pasang PHP 8.4 (`php8.4-fpm`, `php8.4-*`)
lalu sesuaikan `fastcgi_pass` dan nama service di `deploy/nginx`/`preflight`.

---

## 6. Izin folder

```bash
cd /var/www/portal
sudo chown -R www-data:www-data storage bootstrap/cache
sudo find storage bootstrap/cache -type d -exec chmod 775 {} \;
sudo find storage bootstrap/cache -type f -exec chmod 664 {} \;
```

Semua perintah artisan di bawah dijalankan sebagai `www-data` agar file yang
dibuat (cache config, log, dokumen) tetap bisa ditulis FPM:

```bash
sudo -u www-data php artisan ...
```

---

## 7. Database aplikasi & aset

```bash
sudo -u www-data php artisan migrate --force
sudo -u www-data php artisan db:seed --force      # akun awal + role/permission
sudo -u www-data php artisan assets:optimize       # varian .webp (butuh GD+WebP)
sudo -u www-data php artisan optimize             # config + route + view cache

# Symlink media — WAJIB. Kalau public/storage sudah ada (mis. hasil salin
# ZIP dari Windows), storage:link menolak; hapus dulu lalu buat ulang.
rm -rf public/storage
ln -sfn ../storage/app/public public/storage
```

`public/storage` wajib ada: gambar berita/galeri memakai
`asset('storage/...')`. Tanpa symlink, semua gambar 404 walau file-nya ada.
Symlink absolut hasil salin dari Windows (mis. `/d/laragon/...`) juga rusak
di Linux — karena itu dibuat ulang dengan `ln -sfn`.

Seeder memakai `ADMIN_EMAIL`/`ADMIN_PASSWORD` dari `.env`. `ADMIN_PASSWORD`
wajib terisi saat akun admin **dibuat**; kalau kosong seeder berhenti dengan
pesan error, bukan membuat akun yang tidak bisa login. Seeder tidak menimpa
password akun yang sudah ada, jadi akun hasil import tetap memakai password
lamanya. Ganti password akun setelah login pertama.

Di `APP_ENV=production`, seeder **tidak** membuat akun contoh (Admin Bidang,
Karyawan, `test@example.com`) maupun link kerja contoh — hanya role &
permission, akun admin, master menu, dan master bidang/jabatan. Installer
memakai jalur ini secara otomatis.

> Kalau yang dipasang adalah **database import** dari server lama (bukan
> instalasi baru), lewati langkah ini dan ikuti bagian 12 — jangan jalankan
> `db:seed` setelah import.

---

## 8. Nginx + PHP-FPM

```bash
# php.ini khusus aplikasi (upload 10 MB, opcache produksi)
sudo cp deploy/php/99-portal.ini /etc/php/8.5/fpm/conf.d/99-portal.ini
sudo cp deploy/php/99-portal.ini /etc/php/8.5/cli/conf.d/99-portal.ini
sudo systemctl restart php8.5-fpm

# vhost Nginx
sudo cp deploy/nginx/portal-pltu.conf /etc/nginx/sites-available/portal-pltu
sudo nano /etc/nginx/sites-available/portal-pltu   # ganti server_name
sudo ln -sf /etc/nginx/sites-available/portal-pltu /etc/nginx/sites-enabled/portal-pltu
sudo rm -f /etc/nginx/sites-enabled/default
sudo nginx -t && sudo systemctl reload nginx
```

Cek socket FPM yang dipakai Nginx benar:

```bash
ls -l /run/php/php8.5-fpm.sock
```

Kalau nama socket lain, sesuaikan `fastcgi_pass` di vhost (bukan sebaliknya).

---

## 9. HTTPS

```bash
sudo ufw allow OpenSSH
sudo ufw allow 'Nginx Full'
sudo ufw enable

# DNS domain harus sudah mengarah ke IP server
sudo certbot --nginx -d portal.example.go.id
```

Setelah sertifikat terbit, pastikan `APP_URL` memakai `https://` lalu:

```bash
sudo -u www-data php artisan optimize:clear
sudo -u www-data php artisan optimize
sudo systemctl reload php8.5-fpm
```

Di belakang reverse proxy/Cloudflare: gunakan mode **Full (strict)**, dan
pertahankan `fastcgi_param HTTPS $https` di vhost — tanpa itu login akan
berputar kembali ke halaman login.

---

## 10. Verifikasi

```bash
cd /var/www/portal
bash deploy/preflight.sh
```

Skrip memeriksa versi & ekstensi PHP, batas unggah, `.env`, izin folder,
symlink storage, migrasi, tabel `sessions`/`cache`, **setiap gambar berita/
galeri & dokumen tamu yang dirujuk database**, **akun yang bisa login**
(`users:audit`), **kecocokan `ADMIN_EMAIL`/`ADMIN_PASSWORD` di `.env` dengan
akun di database** (dilaporkan sebagai peringatan, karena server hasil import
memakai password lama), `nginx -t`, service FPM, serta HTTP `/up`,
`/admin/login`, dan cookie sesi. Harus keluar dengan "semua pemeriksaan wajib
lolos".

Checklist manual sekali jalan:

1. Buka `https://domain/` — landing page tampil, gambar WebP ter-load.
2. `https://domain/admin/login` — form muncul, tanpa 419/500.
3. Login akun admin → masuk dashboard, tidak balik ke halaman login.
4. Registrasi tamu + unggah dokumen 10 MB → berhasil (bukan 413).
5. Buka detail tamu → unduh dokumen (disajikan lewat route ber-`auth`).
6. Berita/galeri: unggah gambar → tampil di halaman publik.
7. Lupa password → email OTP masuk.
8. `https://domain/up` → 200.

---

## 11. Update rilis berikutnya

```bash
cd /var/www/portal
sudo -u www-data php artisan down --retry=60      # opsional
git pull                                          # atau rsync ulang
sudo -u www-data composer install --no-dev --optimize-autoloader
sudo -u www-data php artisan migrate --force
sudo -u www-data php artisan optimize:clear
sudo -u www-data php artisan optimize
sudo systemctl reload php8.5-fpm                   # WAJIB: opcache.validate_timestamps=0
sudo -u www-data php artisan up
```

Tanpa `reload php8.5-fpm`, kode lama tetap tersaji karena OPcache tidak
memeriksa perubahan file.

---

## 12. Import database + media dari server lama

Dump SQL hanya membawa **path** gambar (`news/abc.jpg`), bukan berkasnya.
Kalau hanya database yang di-import, berita & galeri tampil dengan gambar
rusak/404 walau datanya benar. Keduanya harus masuk bersama.

Satu perintah menangani import aman + salin media + symlink + izin +
verifikasi:

Siapkan dulu sumbernya. Di PC/server lama:

```bash
# bentuk folder yang dikenali import-db.sh
mkdir -p media-backup
cp -a storage/app/public  media-backup/public    # news/, galeri/
cp -a storage/app/private media-backup/private   # documents/dokumen, documents/ktp
tar -czf media-backup.tar.gz media-backup
```

Kirim `media-backup.tar.gz` + dump SQL ke server, lalu:

```bash
sudo mkdir -p /root/backup && sudo tar -xzf media-backup.tar.gz -C /root/backup
# hasil: /root/backup/media-backup/public, /root/backup/media-backup/private
```

```bash
# Sumber yang dipakai skrip:
#   /root/backup/portal.sql.gz
#   /root/backup/media-backup/public/{news,galeri}/...
#   /root/backup/media-backup/private/documents/{dokumen,ktp}/...

cd /var/www/portal
sudo bash deploy/import-db.sh \
  --dump=/root/backup/portal.sql.gz \
  --media=/root/backup/media-backup \
  --fresh --yes
```

Yang dikerjakan skrip tersebut:

1. **Mencegah konflik**: menolak import bila database sudah berisi tabel dan
   dump membawa `CREATE TABLE` — kecuali `--fresh`. Tanpa ini muncul
   "table already exists" atau data ganda.
2. `--fresh` menghapus & membuat ulang database `utf8mb4` (lewat root, atau
   user DB bila punya hak `DROP`).
3. Membuang `DEFINER=...` (view/trigger), `CREATE DATABASE`, dan `USE` dari
   dump agar tidak gagal di MySQL baru; `FOREIGN_KEY_CHECKS=0` selama import.
4. Menjalankan `php artisan migrate --force` untuk migrasi yang belum ada di
   dump. Berhenti dengan pesan jelas bila dump tidak punya tabel `migrations`
   (skema tak bisa dilacak).
5. Menyalin media ke `storage/app/public` (`news/`, `galeri/`) dan
   `storage/app/private` (`documents/`).
6. Membuat ulang `public/storage` (mengganti symlink Windows/folder ZIP) dan
   memperbaiki pemilik/izin.
7. Menjalankan `media:verify` dan mencetak gambar yang masih hilang.

Cek manual kapan saja:

```bash
sudo -u www-data php artisan media:verify          # laporan
sudo -u www-data php artisan media:verify --fix    # rapikan path lama
```

`--fix` memperbaiki path yang bentuknya lama **tetapi berkasnya ada**, mis.
`public/storage/news/x.jpg` → `news/x.jpg` atau
`storage/app/public/galeri/y.jpg` → `galeri/y.jpg` — kasus umum saat dump
berasal dari setup/OS berbeda.

### Akun setelah import

Akun yang ikut ter-import memakai password lamanya (hash bcrypt maupun
argon2id dari server lama sama-sama diterima). Pastikan bisa login:

```bash
# laporan semua akun: hash password, must_change_password, role, dashboard
sudo -u www-data php artisan users:audit

# uji kredensial satu akun (keluar kode 0 bila cocok)
sudo -u www-data php artisan users:audit \
  --email=admin@domain.go.id --password='PasswordLama'
```

Yang dilaporkan `users:audit`:

- **hash password kosong/rusak** → akun tidak mungkin login (perbaiki dengan
  perintah reset di bagian 13).
- **must_change_password** → login berhasil tetapi diarahkan ke halaman ganti
  password; isi password sementara lalu buat password baru.
- **role hilang** (`role_id` menunjuk role yang tidak ikut ter-import) → login
  bisa masuk tetapi menu/akses kosong.
- **route dashboard tidak ada** → setelah login malah error.

Setelah import, **jangan**:

- `php artisan migrate:fresh` — menghapus seluruh data hasil import.
- `php artisan db:seed` — tidak lagi menimpa password akun yang sudah ada,
  tetapi tetap menambahkan akun contoh (Admin Bidang, Karyawan, test user)
  yang tidak diperlukan di server produksi.

Terakhir: `php artisan optimize:clear && php artisan optimize`, lalu buka
`/informasi/berita` dan `/galeri` untuk memastikan gambar tampil.

---

## 13. Troubleshooting

| Gejala | Penyebab | Perbaikan |
| --- | --- | --- |
| **502 Bad Gateway** | socket FPM salah / service mati | `systemctl status php8.5-fpm`, cocokkan `fastcgi_pass` dengan `ls /run/php/*.sock` |
| **413 Request Entity Too Large** | `client_max_body_size` kecil | sudah 12m di vhost; reload nginx |
| **"The file failed to upload"** | `upload_max_filesize` 2M | pasang `99-portal.ini`, restart FPM |
| **500 setelah ubah `.env`** | config ter-cache | `optimize:clear` lalu `optimize` |
| **Login selalu balik ke login** | sesi tidak tersimpan / cookie ditolak | lihat bagian di bawah |
| **419 Page Expired** | cookie CSRF tidak terkirim / `APP_URL` beda host | samakan `APP_URL`, kosongkan `SESSION_DOMAIN`, pastikan `HTTPS $https` |
| **Akun hasil import ditolak ("kredensial tidak cocok")** | password berbeda dengan dugaan / hash kosong | `php artisan users:audit --email=... --password=...`; reset password (bagian di bawah) |
| **Login 500 "does not use the Bcrypt algorithm"** | hash argon2id dari server lama | sudah ditangani `User::passwordMatches()`; jalankan `composer install --no-dev` dengan kode terbaru |
| **Login seeder gagal setelah `db:seed`** | `ADMIN_PASSWORD` kosong saat akun dibuat | isi `.env`, hapus akun bermasalah / reset password (bagian di bawah) |
| **Password berubah sendiri setelah `db:seed`** | seeder versi lama menimpa password | sudah diperbaiki: seeder hanya mengisi password saat akun dibuat |
| **Gambar berita/galeri 404** | symlink storage belum ada / masih symlink Windows | `rm -rf public/storage && ln -sfn ../storage/app/public public/storage` |
| **Gambar 404 padahal file ada** | path di DB masih `public/storage/...` atau berkas tidak ikut saat import | `php artisan media:verify --fix`, atau `deploy/import-db.sh --media=...` |
| **Gambar 403** | pemilik berkas root, Nginx tak bisa baca | `sudo chown -R www-data:www-data storage` |
| **CSS/JS 404** | root Nginx bukan `public/` | perbaiki `root` vhost |
| **`assets:optimize` gagal** | GD tanpa WebP | `apt install php8.5-gd`, cek `gd_info()` |
| **OTP tidak masuk** | `MAIL_MAILER=log` | isi SMTP, atau baca `storage/logs/laravel-*.log` |
| **Perubahan kode tidak terlihat** | OPcache `validate_timestamps=0` | `systemctl reload php8.5-fpm` |

### Tidak bisa login dengan akun seeder atau akun hasil import

Diagnosis dulu, jangan menebak:

```bash
cd /var/www/portal
sudo -u www-data php artisan users:audit
sudo -u www-data php artisan users:audit --email=admin@example.go.id --password='PasswordYangDicoba'
```

Cara membaca hasilnya:

- **password TIDAK COCOK** → password memang berbeda. Reset dengan perintah
  di bawah (akun hasil import yang passwordnya tidak diketahui juga di sini).
- **hash kosong/rusak** → akun dibuat seeder versi lama saat
  `ADMIN_PASSWORD` kosong; reset dengan perintah di bawah.
- **must_change_password: ya** → login sebenarnya berhasil, tetapi diarahkan
  ke `/account/password/notice` untuk mengganti password sementara.
- **role hilang / tanpa role** → login masuk tetapi menu dan akses kosong;
  perbaiki role akun lewat panel admin.

Reset password langsung di server:

```bash
sudo -u www-data php artisan tinker --execute='$u = App\Models\User::where("email", "admin@example.go.id")->first(); $u->forceFill(["password" => Illuminate\Support\Facades\Hash::make("PasswordBaru123"), "must_change_password" => false])->save(); echo "ok\n";'
```

Ganti email dan password sesuai kebutuhan, lalu login ulang. Seeder tidak
lagi menimpa password akun yang sudah ada, jadi `db:seed` tidak akan
mengembalikan password ke `ADMIN_PASSWORD`.

### Login berputar kembali ke halaman login

Urutkan pemeriksaan:

```bash
cd /var/www/portal

# 1. Nilai yang benar-benar dipakai aplikasi (bukan isi .env saja)
sudo -u www-data php artisan tinker --execute="dump(config('app.url'), config('session.driver'), config('session.domain'), config('session.secure'));"

# 2. Tabel sesi ada dan bertambah setelah login
mysql -u portal -p pln_up_imy -e "SELECT COUNT(*) FROM sessions;"

# 3. Cookie sesi benar-benar ter-set (harus ada Set-Cookie)
curl -s -I https://domain-kamu/admin/login | grep -i set-cookie

# 4. Log aplikasi
sudo tail -n 100 storage/logs/laravel-$(date +%F).log
```

Penyebab paling sering, berurutan:

1. `APP_URL` bukan URL yang dibuka (mis. masih `http://PLN-UP-IMY.test`).
2. `SESSION_SECURE_COOKIE=true` padahal diakses `http://`.
3. Nginx tidak mengirim `HTTPS $https` di belakang proxy → Laravel mengira http.
4. `SESSION_DOMAIN` diisi domain lain, atau dibuka via IP.
5. Tabel `sessions` tidak ada / user DB tidak boleh menulis → `migrate --force`.
6. Config lama masih ter-cache → `optimize:clear`.

Cek juga akun: `must_change_password=1` akan mengalihkan ke
`/account/password/notice`, dan role dengan Dashboard Karyawan untuk akun
non-karyawan akan memantulkan `/admin/dashboard` ↔ `/karyawan/dashboard`.

---

## 14. Ringkasan berkas yang harus ada di server

```
/var/www/portal/
├── .env                     ← dibuat dari deploy/env.production.example
├── vendor/                  ← composer install --no-dev
├── public/storage -> ../storage/app/public
├── storage/                 ← milik www-data, dapat ditulis
├── bootstrap/cache/         ← milik www-data, berisi config.php/route.php
└── storage/logs/laravel-*.log
```
