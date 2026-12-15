<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * STATUS BACA NOTIFIKASI TOPBAR ADMIN
 * ------------------------------------------------------------
 * Satu baris = satu akun admin telah membaca satu notifikasi
 * (notification_key unik, mis. "tamu:12", "draft:news:3",
 * "activity:<uuid>"). Dipakai untuk badge unread, aksi tandai
 * satu item dibaca, dan "Tandai semua dibaca" per akun.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admin_notification_reads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('notification_key', 191);
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'notification_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_notification_reads');
    }
};
