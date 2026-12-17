<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Integrasi Pengumuman dengan MASTER BIDANG (tabel bidangs).
 *
 * - `bidang_id` → bidangs.id: bidang target pembaca pengumuman
 *   (NULL untuk pengumuman global / data lama yang belum terpetakan).
 * - Kolom legacy `department_id` tetap dipertahankan: nilainya diturunkan
 *   dari baris Bidang terpilih (Bidang::departmentCode()) agar filter
 *   legacy & kompatibilitas data tetap berjalan.
 * - Backfill: pengumuman lama yang masih memakai department_id dipetakan
 *   ke baris Master Bidang yang cocok (utamakan bidang induk).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('announcements', function (Blueprint $table) {
            $table->foreignId('bidang_id')
                ->nullable()
                ->after('department_id')
                ->constrained('bidangs')
                ->restrictOnDelete();
        });

        $this->backfillBidangIds();
    }

    public function down(): void
    {
        Schema::table('announcements', function (Blueprint $table) {
            $table->dropConstrainedForeignId('bidang_id');
        });
    }

    private function backfillBidangIds(): void
    {
        if (! Schema::hasTable('bidangs') || ! Schema::hasTable('departments')) {
            return;
        }

        $departmentCodes = DB::table('departments')->pluck('code', 'id');

        $rows = DB::table('announcements')
            ->whereNull('bidang_id')
            ->whereNotNull('department_id')
            ->get(['id', 'department_id']);

        foreach ($rows as $row) {
            $code = $departmentCodes[$row->department_id] ?? null;

            if ($code === null || $code === '') {
                continue;
            }

            $bidangId = DB::table('bidangs')
                ->where('department_code', $code)
                ->whereNull('parent_id')
                ->orderBy('id')
                ->value('id')
                ?? DB::table('bidangs')
                    ->where('department_code', $code)
                    ->orderBy('id')
                    ->value('id');

            if ($bidangId !== null) {
                DB::table('announcements')
                    ->where('id', $row->id)
                    ->update(['bidang_id' => $bidangId]);
            }
        }
    }
};
