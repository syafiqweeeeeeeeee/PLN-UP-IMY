<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * NOTIFIKASI KUNJUNGAN TAMU (Portal Karyawan)
 * ------------------------------------------------------------
 * Satu baris = satu pemberitahuan untuk SATU akun karyawan atas
 * SATU data tamu. Unik (user_id, tamu_id) mencegah notifikasi ganda
 * bila data tamu tersimpan/disentuh lebih dari sekali.
 *
 * read_at NULL = belum dibaca (dasar badge unread di lonceng header).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tamu_notifikasis', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tamu_id')->constrained('tamus')->cascadeOnDelete();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'tamu_id']);
            $table->index(['user_id', 'read_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tamu_notifikasis');
    }
};
