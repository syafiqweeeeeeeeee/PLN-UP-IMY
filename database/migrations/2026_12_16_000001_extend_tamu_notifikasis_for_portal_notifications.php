<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PERLUASAN NOTIFIKASI PORTAL KARYAWAN
 * ------------------------------------------------------------
 * Tabel `tamu_notifikasis` menjadi satu sumber notifikasi lonceng
 * Portal Karyawan untuk semua jenis:
 * - tamu       → kunjungan tamu personal
 * - berita     → berita terbaru yang tampil di portal
 * - pengumuman → pengumuman terbaru sesuai target/bidang
 * - link       → link kerja baru sesuai cakupan akses bidang/sub-bidang
 *
 * `tamu_id` dibuat nullable karena notifikasi non-tamu tidak menempel
 * pada satu baris tamu. `type` + `source_type` + `source_id` menjadi
 * identitas stabil untuk mencegah notifikasi ganda per akun.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tamu_notifikasis', function (Blueprint $table) {
            $table->foreignId('tamu_id')->nullable()->change();

            $table->string('type', 20)->default('tamu')->after('user_id');
            $table->string('source_type', 40)->nullable()->after('type');
            $table->unsignedBigInteger('source_id')->nullable()->after('source_type');
            $table->string('title')->nullable()->after('tamu_id');
            $table->text('body')->nullable()->after('title');
            $table->string('url', 500)->nullable()->after('body');

            $table->index(['user_id', 'type']);
            $table->unique(['user_id', 'source_type', 'source_id'], 'tamu_notifikasi_source_unique');
        });
    }

    public function down(): void
    {
        DB::table('tamu_notifikasis')->whereNull('tamu_id')->delete();

        Schema::table('tamu_notifikasis', function (Blueprint $table) {
            $table->dropUnique('tamu_notifikasi_source_unique');
            $table->dropIndex(['user_id', 'type']);
            $table->dropColumn(['type', 'source_type', 'source_id', 'title', 'body', 'url']);
            $table->foreignId('tamu_id')->nullable(false)->change();
        });
    }
};
