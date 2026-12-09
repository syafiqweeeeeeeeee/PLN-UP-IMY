#!/usr/bin/env bash
#
# Preflight server Ubuntu — Portal PLTU Indramayu (Nginx + PHP-FPM).
#
# Jalankan DI SERVER setelah deploy, sebelum menyerahkan alamat ke pengguna:
#   bash deploy/preflight.sh
#
# Versi PHP, service PHP-FPM, dan alamat HTTP dideteksi otomatis (PHP 8.2+,
# termasuk 8.3/8.4/8.5) sehingga tidak perlu disesuaikan manual.
#   PHP_BIN=php8.4   FPM_SERVICE=php8.4-fpm   BASE_URL=https://domain
#   ALLOW_HTTP=1     # izinkan APP_URL http:// untuk server internal tanpa TLS
#
# Keluar dengan status 0 hanya bila semua pemeriksaan WAJIB lolos.
# Pemeriksaan opsional ditandai "PERINGATAN" dan tidak menggagalkan skrip.

set -uo pipefail

APP_DIR="${APP_DIR:-/var/www/portal}"
PHP_BIN="${PHP_BIN:-php}"
BASE_URL="${BASE_URL:-}"
FPM_SERVICE="${FPM_SERVICE:-}"
ALLOW_HTTP="${ALLOW_HTTP:-0}"

cd "$APP_DIR" 2>/dev/null || {
    echo "GAGAL  folder aplikasi tidak ditemukan: $APP_DIR (set APP_DIR=...)"
    exit 1
}

env_get() {
    [ -f .env ] || return 0
    grep -E "^$1=" .env 2>/dev/null | tail -n 1 | cut -d= -f2- \
        | sed -e 's/^"//' -e 's/"$//' -e "s/^'//" -e "s/'$//" || true
}

if [ -z "$BASE_URL" ]; then
    BASE_URL="$(env_get APP_URL)"
    [ -n "$BASE_URL" ] || BASE_URL="http://127.0.0.1"
fi
BASE_URL="${BASE_URL%/}"

fail=0
warn=0

ok()   { printf 'OK      %s\n' "$*"; }
bad()  { printf 'GAGAL   %s\n' "$*"; fail=$((fail + 1)); }
note() { printf 'PERINGATAN  %s\n' "$*"; warn=$((warn + 1)); }

echo "== Versi & ekstensi PHP =="

php_version="$("$PHP_BIN" -r 'echo PHP_VERSION;' 2>/dev/null)"
if [ -z "$php_version" ]; then
    bad "PHP tidak bisa dijalankan ($PHP_BIN)"
elif "$PHP_BIN" -r 'exit(version_compare(PHP_VERSION, "8.2.0", ">=") ? 0 : 1);' 2>/dev/null; then
    ok "PHP $php_version"
else
    bad "PHP $php_version < 8.2 (composer.json butuh ^8.2)"
fi

# Service/socket FPM mengikuti versi PHP yang benar-benar dipakai.
php_short="$("$PHP_BIN" -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;' 2>/dev/null)"
[ -n "$FPM_SERVICE" ] || FPM_SERVICE="php${php_short}-fpm"
fpm_socket="/run/php/php${php_short}-fpm.sock"
if [ -S "$fpm_socket" ]; then
    ok "socket FPM $fpm_socket ada"
else
    note "socket $fpm_socket tidak ditemukan — pastikan php${php_short}-fpm terpasang dan fastcgi_pass di vhost menunjuk socket yang benar"
fi

# Ekstensi wajib: dipakai Laravel, validasi unggah, dan optimasi gambar.
required_ext="ctype curl dom fileinfo filter gd hash mbstring openssl pcre pdo pdo_mysql session tokenizer xml zip json"
for ext in $required_ext; do
    if "$PHP_BIN" -m 2>/dev/null | grep -qix "$ext"; then
        ok "ekstensi $ext"
    else
        bad "ekstensi $ext belum terpasang (sudo apt install php${php_short}-$ext)"
    fi
done

if "$PHP_BIN" -r 'exit(extension_loaded("gd") && (gd_info()["WebP Support"] ?? false) ? 0 : 1);' 2>/dev/null; then
    ok "GD mendukung WebP (dipakai assets:optimize)"
else
    bad "GD tanpa dukungan WebP — php artisan assets:optimize akan gagal"
fi

echo
echo "== Batas unggah PHP =="

upload_max="$("$PHP_BIN" -r 'echo ini_get("upload_max_filesize");' 2>/dev/null)"
post_max="$("$PHP_BIN" -r 'echo ini_get("post_max_size");' 2>/dev/null)"
echo "        upload_max_filesize=$upload_max post_max_size=$post_max memory_limit=$("$PHP_BIN" -r 'echo ini_get("memory_limit");')"

"$PHP_BIN" -r 'exit(ini_parse_quantity(ini_get("upload_max_filesize")) >= 10 * 1024 * 1024 ? 0 : 1);' 2>/dev/null \
    && ok "upload_max_filesize >= 10 MB (dokumen tamu)" \
    || bad "upload_max_filesize < 10 MB — pasang deploy/php/99-portal.ini"

"$PHP_BIN" -r 'exit(ini_parse_quantity(ini_get("post_max_size")) >= ini_parse_quantity(ini_get("upload_max_filesize")) ? 0 : 1);' 2>/dev/null \
    && ok "post_max_size >= upload_max_filesize" \
    || bad "post_max_size harus >= upload_max_filesize"

echo
echo "== Berkas .env =="

if [ -f .env ]; then
    ok ".env ada"
else
    bad ".env tidak ada — cp deploy/env.production.example .env && php artisan key:generate"
fi

if grep -qE '^APP_KEY=base64:.{20,}' .env 2>/dev/null; then
    ok "APP_KEY terisi"
else
    bad "APP_KEY kosong — php artisan key:generate"
fi

grep -qE '^APP_ENV=production$' .env 2>/dev/null && ok "APP_ENV=production" || note "APP_ENV bukan production"
grep -qE '^APP_DEBUG=false$' .env 2>/dev/null && ok "APP_DEBUG=false" || bad "APP_DEBUG harus false di server"
if grep -qE '^APP_URL=https://' .env 2>/dev/null; then
    ok "APP_URL memakai https"
elif [ "$ALLOW_HTTP" = "1" ]; then
    note "APP_URL belum https (diizinkan lewat ALLOW_HTTP=1) — segera pasang TLS"
else
    bad "APP_URL harus https://<domain> (atau set ALLOW_HTTP=1 untuk server internal tanpa TLS)"
fi
grep -qE '^SESSION_DRIVER=database$' .env 2>/dev/null && ok "SESSION_DRIVER=database" || note "SESSION_DRIVER bukan database (config default: database)"
if grep -qE '^SESSION_DOMAIN=' .env 2>/dev/null && ! grep -qE '^SESSION_DOMAIN=(null|)$' .env; then
    bad "SESSION_DOMAIN terisi — kosongkan agar cookie berlaku di domain/IP yang dipakai"
else
    ok "SESSION_DOMAIN kosong"
fi
grep -qE '^SESSION_SECURE_COOKIE=true' .env 2>/dev/null && note "SESSION_SECURE_COOKIE=true — pastikan situs memang hanya https"

if grep -qE '^ADMIN_PASSWORD=.+' .env 2>/dev/null; then
    ok "ADMIN_PASSWORD terisi"
else
    note "ADMIN_PASSWORD kosong — bila seeder belum jalan, isi dulu; bila sudah, akun admin punya password kosong dan tidak bisa login (lihat bagian 13 runbook)"
fi

echo
echo "== Izin folder =="

for dir in storage storage/app storage/app/private storage/app/public storage/framework storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache; do
    [ -d "$dir" ] || mkdir -p "$dir" 2>/dev/null
    if [ -w "$dir" ]; then
        ok "$dir dapat ditulis"
    else
        bad "$dir tidak dapat ditulis — sudo chown -R www-data:www-data storage bootstrap/cache"
    fi
done

if [ -L public/storage ] || [ -d public/storage ]; then
    ok "public/storage ada (gambar berita/galeri terlayani)"
else
    bad "public/storage belum ada — php artisan storage:link"
fi

echo
echo "== Aplikasi Laravel =="

if "$PHP_BIN" artisan --version >/dev/null 2>&1; then
    ok "$("$PHP_BIN" artisan --version)"
else
    bad "php artisan gagal — cek vendor/ (composer install --no-dev) dan .env"
fi

if [ -f bootstrap/cache/config.php ]; then
    ok "config ter-cache (produksi)"
else
    note "config belum di-cache — jalankan php artisan optimize"
fi

pending="$("$PHP_BIN" artisan migrate:status --no-interaction 2>/dev/null | grep -ciE 'pending')"
if [ "$pending" = "0" ]; then
    ok "tidak ada migrasi pending"
else
    bad "ada $pending migrasi pending — php artisan migrate --force"
fi

tables_ok="$("$PHP_BIN" artisan tinker --execute="echo Schema::hasTable('sessions') && Schema::hasTable('cache') && Schema::hasTable('users') ? 'ADA' : 'TIDAK';" 2>/dev/null | tr -d '\r')"
case "$tables_ok" in
    *ADA*) ok "tabel sessions, cache, users ada" ;;
    *)     bad "tabel inti belum lengkap — jalankan php artisan migrate --force" ;;
esac

media_out="$("$PHP_BIN" artisan media:verify --limit=5 2>&1)"
if [ $? -eq 0 ]; then
    ok "semua gambar berita/galeri & dokumen tamu ditemukan"
else
    bad "ada berkas media yang dirujuk database tapi tidak ada di storage:"
    printf '%s\n' "$media_out" | grep -E 'HILANG|PATH LAMA|public/storage' | head -8 | sed 's/^/        /'
    echo "        Perbaiki: salin media dari server lama lalu php artisan media:verify"
fi

users_out="$("$PHP_BIN" artisan users:audit 2>&1)"
if [ $? -eq 0 ]; then
    ok "semua akun punya hash password yang bisa dipakai login"
else
    bad "ada akun yang bermasalah (tidak bisa login / role hilang):"
    printf '%s\n' "$users_out" | grep -E 'TIDAK bisa login|tanpa role|tidak ada di tabel roles|Tidak ada akun' | head -8 | sed 's/^/        /'
    echo "        Periksa: php artisan users:audit --email=<email> --password=<password>"
fi

# Uji langsung kredensial admin dari .env: inti dari "bisa login setelah
# deploy". Nilai password hanya dipakai di dalam perintah dan tidak dicetak.
admin_email="$(grep -E '^ADMIN_EMAIL=' .env 2>/dev/null | tail -n 1 | cut -d= -f2- | tr -d '\"' | tr -d "'")"
admin_password="$(grep -E '^ADMIN_PASSWORD=' .env 2>/dev/null | tail -n 1 | cut -d= -f2- | tr -d '\"' | tr -d "'")"

if [ -n "$admin_email" ] && [ -n "$admin_password" ]; then
    cred_out="$("$PHP_BIN" artisan users:audit --email="$admin_email" --password="$admin_password" 2>&1)"

    if printf '%s\n' "$cred_out" | grep -q 'password: COCOK'; then
        ok "kredensial admin $admin_email cocok — bisa login"
    elif printf '%s\n' "$cred_out" | grep -q 'akun tidak ditemukan'; then
        note "akun ADMIN_EMAIL=$admin_email belum ada — jalankan db:seed untuk instalasi baru, atau sesuaikan ADMIN_EMAIL"
    else
        note "ADMIN_PASSWORD di .env tidak cocok dengan $admin_email — pakai password lama atau reset password (bagian 13 runbook)"
    fi
else
    note "ADMIN_EMAIL/ADMIN_PASSWORD kosong di .env — kredensial admin tidak diuji"
fi

echo
echo "== Layanan web =="

if command -v nginx >/dev/null 2>&1; then
    # nginx -t butuh akses tulis ke file log, jadi sebagai user biasa
    # bisa gagal karena izin (bukan karena konfigurasi). Coba sudo -n dulu.
    if sudo -n nginx -t >/dev/null 2>&1 || nginx -t >/dev/null 2>&1; then
        ok "nginx -t lolos"
    else
        note "nginx -t tidak bisa dijalankan tanpa sudo — jalankan: sudo nginx -t"
    fi
else
    note "nginx tidak ditemukan di PATH"
fi

if command -v systemctl >/dev/null 2>&1; then
    systemctl is-active --quiet "$FPM_SERVICE" && ok "$FPM_SERVICE aktif" || bad "$FPM_SERVICE tidak aktif — sudo systemctl start $FPM_SERVICE"
fi

echo
echo "== HTTP =="

if command -v curl >/dev/null 2>&1; then
    # curl tetap menulis kode 000 saat koneksi gagal, jadi jangan
    # menambahkan "|| echo 000" (hasilnya bisa "000000").
    code="$(curl -s -o /dev/null -w '%{http_code}' --max-time 10 "$BASE_URL/up" 2>/dev/null)"
    [ -n "$code" ] || code=000
    if [ "$code" = "200" ]; then
        ok "GET $BASE_URL/up -> 200"
    else
        bad "GET $BASE_URL/up -> $code (bukan 200)"
    fi

    code="$(curl -s -o /dev/null -w '%{http_code}' --max-time 10 "$BASE_URL/admin/login" 2>/dev/null)"
    [ -n "$code" ] || code=000
    if [ "$code" = "200" ]; then
        ok "GET $BASE_URL/admin/login -> 200"
    else
        bad "GET $BASE_URL/admin/login -> $code"
    fi

    if curl -s -I --max-time 10 "$BASE_URL/admin/login" | grep -qi 'set-cookie:.*session'; then
        ok "cookie sesi ter-set pada halaman login"
    else
        bad "cookie sesi tidak ter-set — login akan selalu balik ke halaman login"
    fi
else
    note "curl tidak ditemukan — lewati pemeriksaan HTTP"
fi

echo
if [ "$fail" -eq 0 ]; then
    printf 'HASIL: semua pemeriksaan wajib lolos'
    [ "$warn" -gt 0 ] && printf ' (%s peringatan)' "$warn"
    printf '\n'
    exit 0
fi

printf 'HASIL: %s pemeriksaan GAGAL, %s peringatan\n' "$fail" "$warn"
exit 1
