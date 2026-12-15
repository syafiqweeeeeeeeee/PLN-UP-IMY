<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Login memakai NID (Nomor Induk Pegawai/Karyawan) + password.
 *
 * - Kolom `users.nid` ditambahkan dan diberi unique index.
 * - Akun lama diisi (backfill) dari `employee_profiles.nid`, lalu dari
 *   `karyawans.nid` yang emailnya sama, dan terakhir memakai email akun
 *   sebagai identitas login darurat agar admin lama tidak terkunci.
 * - Email tidak lagi menjadi identitas login; dibuat nullable karena akun
 *   dari Data Karyawan boleh dibuat tanpa email. Email tetap dipakai untuk
 *   data kontak/notifikasi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('nid', 30)->nullable()->after('email');
            $table->string('email')->nullable()->change();
        });

        $used = [];

        DB::table('users')->orderBy('id')->chunkById(200, function ($users) use (&$used): void {
            foreach ($users as $user) {
                $nid = DB::table('employee_profiles')
                    ->where('user_id', $user->id)
                    ->whereNotNull('nid')
                    ->where('nid', '!=', '')
                    ->value('nid');

                if (($nid === null || $nid === '') && ! empty($user->email)) {
                    $nid = DB::table('karyawans')
                        ->where('email', $user->email)
                        ->whereNotNull('nid')
                        ->value('nid');
                }

                if (($nid === null || $nid === '')
                    && ! empty($user->email)
                    && $user->email === config('services.admin.email')) {
                    $nid = (string) config('services.admin.nid', 'ADMIN');
                }

                if ($nid === null || $nid === '') {
                    $nid = ! empty($user->email)
                        ? $user->email
                        : 'USER-' . $user->id;
                }

                // Hindari bentrok unique index untuk data lama yang ganda.
                $base = $nid;
                $suffix = 1;
                while (isset($used[$nid])) {
                    $nid = $base . '-' . $suffix++;
                }
                $used[$nid] = true;

                DB::table('users')->where('id', $user->id)->update(['nid' => $nid]);
            }
        });

        Schema::table('users', function (Blueprint $table) {
            $table->unique('nid');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['nid']);
            $table->dropColumn('nid');
        });
    }
};
