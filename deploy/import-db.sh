#!/usr/bin/env bash
#
# Import database + media Portal PLTU Indramayu tanpa konflik.
#
# Menangani hal yang biasanya membuat gambar berita/galeri tidak tampil
# setelah pindah server:
#   1. database lama sudah berisi tabel  -> wajib --fresh (drop & create)
#   2. dump membawa DEFINER/CREATE DATABASE/USE yang gagal di MySQL baru
#   3. berkas media (news/, galeri/, dokumen/) tidak ikut ter-import
#   4. public/storage masih symlink Windows / folder hasil salin ZIP
#   5. pemilik berkas root sehingga Nginx (www-data) tidak bisa membaca
#
# Pemakaian:
#   sudo bash deploy/import-db.sh --dump=/root/backup.sql --media=/root/media --fresh --yes
#
#   --dump=PATH    dump .sql atau .sql.gz (wajib)
#   --media=PATH   folder media dari server lama (opsional tapi sangat disarankan)
#                  Isi yang dikenali:
#                    PATH/public/...  -> storage/app/public
#                    PATH/private/... -> storage/app/private
#                  atau langsung PATH/news, PATH/galeri (dianggap isi storage/app/public)
#   --fresh        hapus & buat ulang database sebelum import (wajib bila sudah ada tabel)
#   --yes          jangan minta konfirmasi (untuk otomatisasi)
#   --skip-migrate lewati php artisan migrate setelah import
#
# JANGAN menjalankan `php artisan db:seed` setelah import: akun yang sudah
# ada tidak ditimpa passwordnya, tetapi seeder menambahkan akun contoh yang
# tidak diperlukan di produksi.

set -euo pipefail

APP_DIR="${APP_DIR:-/var/www/portal}"
APP_USER="${APP_USER:-www-data}"
DUMP=""
MEDIA=""
FRESH=0
ASSUME_YES=0
SKIP_MIGRATE=0

log()  { printf '[import] %s\n' "$*"; }
die()  { printf '[import] GAGAL: %s\n' "$*" >&2; exit 1; }

for arg in "$@"; do
    case "$arg" in
        --dump=*)         DUMP="${arg#*=}" ;;
        --media=*)        MEDIA="${arg#*=}" ;;
        --fresh)          FRESH=1 ;;
        --yes)            ASSUME_YES=1 ;;
        --skip-migrate)   SKIP_MIGRATE=1 ;;
        -h|--help)        sed -n '2,30p' "$0"; exit 0 ;;
        *)                die "argumen tidak dikenal: $arg (pakai --help)" ;;
    esac
done

[ -n "$DUMP" ] || die "wajib --dump=/path/backup.sql"
[ -f "$DUMP" ] || die "dump tidak ditemukan: $DUMP"
[ -s "$DUMP" ] || die "dump kosong: $DUMP"

cd "$APP_DIR" 2>/dev/null || die "folder aplikasi tidak ditemukan: $APP_DIR (set APP_DIR=...)"
[ -f .env ] || die ".env belum ada — siapkan dulu (lihat deploy/README-ubuntu-server.md)"

command -v mysql >/dev/null 2>&1 || die "klien mysql tidak terpasang (sudo apt install mysql-client)"

# ---------------------------------------------------------------- baca .env
env_get() {
    grep -E "^$1=" .env | tail -n 1 | cut -d= -f2- \
        | sed -e 's/^"//' -e 's/"$//' -e "s/^'//" -e "s/'$//"
}

DB_HOST="$(env_get DB_HOST)";       DB_HOST="${DB_HOST:-127.0.0.1}"
DB_PORT="$(env_get DB_PORT)";       DB_PORT="${DB_PORT:-3306}"
DB_NAME="$(env_get DB_DATABASE)"
DB_USER="$(env_get DB_USERNAME)"
DB_PASS="$(env_get DB_PASSWORD)"

[ -n "$DB_NAME" ] || die "DB_DATABASE kosong di .env"
[ -n "$DB_USER" ] || die "DB_USERNAME kosong di .env"

export MYSQL_PWD="$DB_PASS"
MYSQL=(mysql -h "$DB_HOST" -P "$DB_PORT" -u "$DB_USER" --default-character-set=utf8mb4)

$MYSQL -e 'SELECT 1' >/dev/null 2>&1 || die "tidak bisa terhubung ke MySQL ($DB_USER@$DB_HOST:$DB_PORT). Cek DB_* di .env."

run_artisan() {
    if [ "$(id -u)" = "0" ] && id "$APP_USER" >/dev/null 2>&1; then
        sudo -u "$APP_USER" php artisan "$@"
    else
        php artisan "$@"
    fi
}

# ------------------------------------------------- cek isi & jenis dump
IS_GZ=0
case "$DUMP" in *.gz) IS_GZ=1 ;; esac

read_dump() {
    if [ "$IS_GZ" = "1" ]; then gzip -dc "$DUMP"; else cat "$DUMP"; fi
}

# Deteksi CREATE TABLE tanpa men-decompress seluruh dump dua kali.
DUMP_HAS_SCHEMA=0
# pipefail dimatikan di subshell: head/grep berhenti lebih awal dan membuat
# gzip mati dengan SIGPIPE (141) yang bukan berarti "tidak ada CREATE TABLE".
if ( set +o pipefail; read_dump | head -c 20000000 | grep -qiE '^CREATE TABLE|^/\*!40.*CREATE TABLE' ); then
    DUMP_HAS_SCHEMA=1
fi

TABLE_COUNT="$($MYSQL -N -B -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = '$DB_NAME'")"
log "database '$DB_NAME' berisi $TABLE_COUNT tabel; dump $([ "$DUMP_HAS_SCHEMA" = 1 ] && echo 'berisi skema (CREATE TABLE)' || echo 'data saja (INSERT)')"

# ----------------------------------------------------- tangani konflik DB
if [ "$TABLE_COUNT" -gt 0 ]; then
    if [ "$DUMP_HAS_SCHEMA" = "1" ] && [ "$FRESH" != "1" ]; then
        die "database sudah berisi tabel dan dump membawa CREATE TABLE.
       Jalankan ulang dengan --fresh (menghapus seluruh isi database '$DB_NAME'),
       atau import ke database kosong yang berbeda lewat DB_DATABASE di .env."
    fi

    if [ "$DUMP_HAS_SCHEMA" = "0" ] && [ "$TABLE_COUNT" -gt 0 ]; then
        log "PERINGATAN: import data ke tabel yang sudah berisi bisa gagal karena duplikat primary key."
        log "            Kosongkan dulu tabelnya atau gunakan --fresh."
    fi

    if [ "$FRESH" = "1" ]; then
        if [ "$ASSUME_YES" != "1" ]; then
            printf '[import] HAPUS SELURUH DATABASE %s lalu import %s? [y/N] ' "$DB_NAME" "$DUMP"
            read -r answer || answer=""
            case "$answer" in y|Y|ya|YA) ;; *) die "dibatalkan" ;; esac
        fi

        log "menghapus & membuat ulang database $DB_NAME"
        if sudo -n mysql -e 'SELECT 1' >/dev/null 2>&1; then
            sudo mysql -e "DROP DATABASE IF EXISTS \`$DB_NAME\`;
                           CREATE DATABASE \`$DB_NAME\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
        else
            # User aplikasi mungkin tidak punya hak DROP DATABASE.
            $MYSQL -e "DROP DATABASE \`$DB_NAME\`;
                       CREATE DATABASE \`$DB_NAME\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;" \
                || die "gagal drop/create database. Jalankan sebagai root atau minta DBA membuat database kosong."
        fi
    fi
fi

# --------------------------------------------------------------- import
log "mengimpor $DUMP ..."

# DEFINER (view/trigger/procedure) dan CREATE DATABASE/USE dari server lama
# membuat import gagal di MySQL baru — dibuang saat streaming.
filter_dump() {
    read_dump | sed -E \
        -e 's/DEFINER=`[^`]*`@`[^`]*`//g' \
        -e 's/DEFINER="[^"]*"@"[^"]*"//g' \
        -e '/^CREATE DATABASE /Id' \
        -e '/^USE /Id' \
        -e '/^CREATE DATABASE /d'
}

{
    printf 'SET FOREIGN_KEY_CHECKS=0;\nSET UNIQUE_CHECKS=0;\nSET NAMES utf8mb4;\n'
    filter_dump
    printf '\nSET FOREIGN_KEY_CHECKS=1;\nSET UNIQUE_CHECKS=1;\n'
} | $MYSQL --binary-mode || die "import gagal (lihat pesan MySQL di atas). Database mungkin setengah terisi — jalankan ulang dengan --fresh."

log "import selesai"

# ------------------------------------------------- cek tabel migrations
HAS_MIGRATIONS="$($MYSQL -N -B -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = '$DB_NAME' AND table_name = 'migrations'")"
if [ "$HAS_MIGRATIONS" = "0" ]; then
    die "dump tidak berisi tabel 'migrations'.
       Skema tidak bisa dilacak. Pilihan yang aman:
         1. php artisan migrate:fresh --force   (skema dari kode, data kosong)
         2. import ulang dump yang menyertakan tabel migrations
       Jangan lanjut sebelum ini beres."
fi

if [ "$SKIP_MIGRATE" != "1" ]; then
    log "menerapkan migrasi yang belum ada di dump (aman, tidak menghapus data)"
    run_artisan migrate --force
fi

# --------------------------------------------------------------- media
if [ -n "$MEDIA" ]; then
    [ -d "$MEDIA" ] || die "folder media tidak ditemukan: $MEDIA"

    mkdir -p storage/app/public storage/app/private
    copy_tree() {
        local src="$1" dst="$2"
        mkdir -p "$dst"
        if command -v rsync >/dev/null 2>&1; then
            rsync -a "$src"/ "$dst"/
        else
            cp -a "$src"/. "$dst"/
        fi
    }

    if [ -d "$MEDIA/public" ]; then
        copy_tree "$MEDIA/public" storage/app/public
        log "media publik disalin dari $MEDIA/public"
    elif [ -d "$MEDIA/news" ] || [ -d "$MEDIA/galeri" ]; then
        copy_tree "$MEDIA" storage/app/public
        log "media publik disalin dari $MEDIA"
    else
        log "PERINGATAN: $MEDIA tidak berisi folder public/, news/, atau galeri/"
    fi

    if [ -d "$MEDIA/private" ]; then
        copy_tree "$MEDIA/private" storage/app/private
        log "dokumen privat disalin dari $MEDIA/private"
    fi
else
    log "PERINGATAN: --media tidak diberikan. Berkas gambar TIDAK disalin;"
    log "            gambar berita/galeri akan 404 sampai folder media disalin ke"
    log "            storage/app/public (news/, galeri/) dan storage/app/private (documents/)."
fi

# ------------------------------------------------- symlink & izin
log "menyiapkan public/storage"
# public/storage hasil salin ZIP dari Windows bisa berupa folder atau
# symlink rusak/absolut (mis. /d/laragon/...). Hapus lalu buat symlink
# relatif — cara ini tidak butuh hak tulis milik www-data di public/.
rm -rf public/storage
ln -sfn ../storage/app/public public/storage
[ -e public/storage ] || die "gagal membuat public/storage (cek izin folder public/)"

if [ "$(id -u)" = "0" ]; then
    chown -R "$APP_USER:$APP_USER" storage bootstrap/cache
else
    log "PERINGATAN: bukan root — pastikan pemilik storage/ adalah $APP_USER:"
    log "            sudo chown -R $APP_USER:$APP_USER $APP_DIR/storage $APP_DIR/bootstrap/cache"
fi
find storage bootstrap/cache -type d -exec chmod 775 {} \; 2>/dev/null || true
find storage bootstrap/cache -type f -exec chmod 664 {} \; 2>/dev/null || true
log "izin storage/bootstrap-cache disiapkan"

# --------------------------------------------------------------- verifikasi
log "memeriksa referensi media di database ..."
if run_artisan media:verify --limit=10; then
    log "selesai: database & media siap dipakai."
else
    log "PERINGATAN: ada berkas media yang belum ditemukan (daftar di atas)."
    log "           Salin folder media dari server lama lalu jalankan: php artisan media:verify"
fi

cat <<'EOF'

Catatan penting:
  - JANGAN menjalankan `php artisan db:seed` setelah import — akun lama tetap
    memakai password lamanya, tetapi seeder menambahkan akun contoh yang tidak
    diperlukan di produksi.
  - Setelah import, bersihkan cache: php artisan optimize:clear && php artisan optimize
  - Uji: buka /informasi/berita dan /galeri, pastikan gambar tampil.
EOF
