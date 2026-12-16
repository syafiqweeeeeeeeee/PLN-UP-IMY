<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/**
 * Tamu — buku registrasi pengunjung kantor/instansi.
 *
 * Kolom status: checked_in_at / checked_out_at (null = belum).
 * Helper isCheckedin() & durasiKunjungan() memudahkan front office.
 *
 * Alur verifikasi admin: status_verifikasi "menunggu" -> "disetujui"
 * / "ditolak" (keputusan tercatat di verified_at / verified_by).
 */
class Tamu extends Model
{
    protected $table = 'tamus';

    /** Status verifikasi kunjungan. */
    public const STATUS_MENUNGGU = 'menunggu';
    public const STATUS_DISETUJUI = 'disetujui';
    public const STATUS_DITOLAK   = 'ditolak';

    /*
     * STATUS KUNJUNGAN (alur check-in / check-out) — DITURUNKAN dari
     * timestamp `checked_in_at` / `checked_out_at`, bukan kolom baru,
     * supaya tidak ada data status yang redundan / bisa tidak sinkron:
     *
     *   belum_checkin  kunjungan disetujui, tamu belum tiba
     *   berkunjung     sudah check-in, belum check-out
     *   selesai        sudah check-out
     */
    public const KUNJUNGAN_BELUM       = 'belum_checkin';
    public const KUNJUNGAN_BERKUNJUNG  = 'berkunjung';
    public const KUNJUNGAN_SELESAI     = 'selesai';

    /**
     * Pilihan jam mulai kunjungan (dropdown form).
     * Sesi pagi 08:00–11:30 & sesi siang 13:00–16:00;
     * jam 12:00–13:00 adalah istirahat (tidak ada slot).
     */
    public const SLOT_JAM = ['08:00', '09:00', '10:00', '11:00', '13:00', '14:00', '15:00'];

    /**
     * Hanya field input publik yang boleh diisi massal. Field status
     * verifikasi, penautan akun, dan check-in/out WAJIB diisi lewat
     * forceFill()/method domain setelah otorisasi agar tidak bisa
     * dimanipulasi lewat mass assignment.
     */
    protected $fillable = [
        'nik',
        'nama',
        'instansi',
        'no_hp',
        'email',
        'dokumen_zip',
        'tujuan_ditemui',
        'jabatan_ditemui',
        'orang_ditemui',
        'jumlah_tamu',
        'tanggal_kunjungan',
        'keperluan',
    ];

    protected $casts = [
        'jumlah_tamu'       => 'integer',
        'tanggal_kunjungan' => 'datetime',
        'checked_in_at'     => 'datetime',
        'checked_out_at'    => 'datetime',
        'verified_at'       => 'datetime',
    ];

    /**
     * Relasi akun "orang yang ditemui" — dasar otorisasi Portal
     * Karyawan (bukan pencocokan nama teks yang bisa berubah).
     */
    public function orangDitemuiUser(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class, 'orang_ditemui_user_id');
    }

    /**
     * Tentukan akun "orang yang ditemui" dari nama yang dikirim form.
     *
     * Nama tetap menjadi sumber kebenaran (tamu boleh mengetik siapa pun),
     * tetapi hasilnya diterjemahkan sekali ke users.id agar otorisasi
     * portal tidak bergantung pada teks yang bisa berubah.
     *
     * `$karyawanId` (opsional, dari dropdown form) adalah karyawans.id —
     * kunci publik yang sudah divalidasi server (aktif, menduduki jabatan,
     * dan namanya cocok). Bila tertaut ke akun lewat employee_profiles,
     * akun itu yang dipakai; client TIDAK perlu (dan tidak dikirimi)
     * users.id atau nid. `$explicitId` dipertahankan untuk kompatibilitas
     * pemanggil lama dan tetap dicek cocok namanya.
     */
    public static function resolveOrangDitemuiUserId(?string $nama, mixed $explicitId = null, mixed $karyawanId = null): ?int
    {
        $nama = trim((string) $nama);

        if ($nama === '') {
            return null;
        }

        $cocokkan = static fn ($query) => $query
            ->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower($nama)])
            ->orderBy('id');

        $karyawanId = (int) ($karyawanId ?? 0);

        if ($karyawanId > 0) {
            $profil = \App\Models\EmployeeProfile::query()
                ->where('karyawan_id', $karyawanId)
                ->whereHas('user', fn ($query) => $cocokkan($query))
                ->orderBy('id')
                ->first();

            if ($profil !== null && $profil->user_id !== null) {
                return (int) $profil->user_id;
            }
        }

        $explicitId = (int) ($explicitId ?? 0);

        if ($explicitId > 0) {
            $kandidat = User::query()->find($explicitId);

            if ($kandidat !== null
                && mb_strtolower(trim((string) $kandidat->name)) === mb_strtolower($nama)) {
                return (int) $kandidat->id;
            }
        }

        $id = $cocokkan(User::query())->value('id');

        return $id !== null ? (int) $id : null;
    }

    /**
     * Relasi user yang mengambil keputusan verifikasi (approve / batalkan).
     * Menghubungkan verified_by ke Model User.
     */
    public function verifier(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    /**
     * Nama verifier untuk log tampilan (fallback "—" bila data lama
     * belum memiliki verified_by).
     */
    public function getVerifierNameAttribute(): string
    {
        return $this->verifier?->name ?? '—';
    }

    /**
     * Role verifier untuk log: "Admin" (Super Admin / Admin Bidang)
     * atau "Karyawan" (orang yang ditemui sendiri).
     */
    public function getVerifierRoleLabelAttribute(): string
    {
        $verifier = $this->verifier;

        if ($verifier === null) {
            return 'Sistem';
        }

        return ($verifier->isSuperAdmin() || $verifier->isDepartmentAdmin())
            ? 'Admin'
            : 'Karyawan';
    }

    /**
     * Label status verifikasi dalam bahasa Indonesia (untuk badge UI).
     */
    public function getVerifikasiLabelAttribute(): string
    {
        return match ($this->status_verifikasi) {
            self::STATUS_DISETUJUI => 'Disetujui',
            self::STATUS_DITOLAK   => 'Ditolak',
            default                => 'Menunggu',
        };
    }

    /**
     * Apakah tamu memiliki lampiran dokumen (ZIP).
     */
    public function hasDokumen(): bool
    {
        return ! empty($this->dokumen_zip);
    }

    /**
     * URL unduh dokumen ZIP — disajikan lewat route PRIVAT
     * (admin.tamu.dokumen) yang meng-stream file dari disk private.
     *
     * Route berada di grup middleware auth + permission:tamu.view,
     * sehingga dokumen tidak bisa diakses publik via /storage.
     */
    public function getDokumenZipUrlAttribute(): ?string
    {
        if (! $this->dokumen_zip) {
            return null;
        }

        return route('admin.tamu.dokumen', $this);
    }

    /**
     * URL unduh dokumen ZIP untuk konteks Portal Karyawan — sama-sama
     * disajikan privat via route ber-auth (karyawan.tamu.dokumen,
     * dijaga permission:tamu.view) sehingga tetap tidak bisa diakses
     * publik via /storage.
     */
    public function getDokumenZipUrlKaryawanAttribute(): ?string
    {
        if (! $this->dokumen_zip) {
            return null;
        }

        return route('karyawan.tamu.dokumen', $this);
    }

    /**
     * URL dokumen untuk halaman Kunjungan Tamu Portal Karyawan — route
     * ini hanya mengizinkan pemilik kunjungan (orang_ditemui_user_id).
     */
    public function getDokumenZipUrlKunjunganAttribute(): ?string
    {
        if (! $this->dokumen_zip) {
            return null;
        }

        return route('karyawan.kunjungan-tamu.dokumen', $this);
    }

    /**
     * Nomor HP dalam format internasional (awalan 08 -> 62)
     * untuk link click-to-chat WhatsApp.
     */
    public function getWaNumberAttribute(): string
    {
        $digits = preg_replace('/\D/', '', (string) $this->no_hp);

        // 0xxxxxxxxxx  -> 62xxxxxxxxxx
        // 8xxxxxxxxxx  -> 62xxxxxxxxxx (user lupa mengetik 0)
        // 62xxxxxxxxxx -> sudah benar
        if (str_starts_with($digits, '0')) {
            $digits = '62' . substr($digits, 1);
        } elseif (str_starts_with($digits, '8')) {
            $digits = '62' . $digits;
        }

        return $digits;
    }

    /**
     * URL click-to-chat WhatsApp dengan template pesan konfirmasi
     * kunjungan yang sudah terisi nama tamu.
     */
    public function getWaChatUrlAttribute(): string
    {
        $message = "Halo Bpk/Ibu {$this->nama}, terkait pendaftaran kunjungan "
            . "Anda di PT PLN Nusantara Power UP PLTU Indramayu, "
            . "kami ingin mengonfirmasi jadwal kunjungan Anda. Terima kasih.";

        return 'https://wa.me/' . $this->wa_number . '?text=' . rawurlencode($message);
    }

    /**
     * Pesan WA konfirmasi kunjungan DIIZINKAN (disetujui admin).
     * Menyertakan jadwal kunjungan yang disetujui.
     */
    public function getPesanWaDisetujuiAttribute(): string
    {
        return "Halo Bpk/Ibu {$this->nama}, pendaftaran kunjungan Anda di "
            . "PT PLN Nusantara Power UP PLTU Indramayu telah DIIZINKAN.\n\n"
            . "Jadwal kunjungan: {$this->tanggal_kunjungan?->format('Y-m-d H:i')} WIB\n"
            . "Yang akan ditemui: {$this->tujuan_ditemui}\n"
            . "Jumlah tamu: {$this->jumlah_tamu} orang\n\n"
            . "Silakan tunjukkan pesan ini dan membawa identitas diri (KTP) "
            . "saat tiba di front office. Terima kasih.";
    }

    /**
     * Pesan WA konfirmasi kunjungan DITOLAK (ditolak admin).
     */
    public function getPesanWaDitolakAttribute(): string
    {
        return "Halo Bpk/Ibu {$this->nama}, mohon maaf pendaftaran kunjungan Anda di "
            . "PT PLN Nusantara Power UP PLTU Indramayu pada "
            . "{$this->tanggal_kunjungan?->format('Y-m-d H:i')} WIB "
            . "belum dapat kami izinkan.\n\n"
            . "Silakan hubungi petugas atau lakukan pendaftaran ulang di waktu lain. "
            . "Terima kasih atas pengertiannya.";
    }

    /**
     * URL wa.me dengan pesan DIIZINKAN — dibuka saat admin menyetujui.
     */
    public function getWaApproveUrlAttribute(): string
    {
        return 'https://wa.me/' . $this->wa_number . '?text=' . rawurlencode($this->pesan_wa_disetujui);
    }

    /**
     * URL wa.me dengan pesan DITOLAK — dibuka saat admin menolak.
     */
    public function getWaRejectUrlAttribute(): string
    {
        return 'https://wa.me/' . $this->wa_number . '?text=' . rawurlencode($this->pesan_wa_ditolak);
    }

    /**
     * Link mailto dengan subjek email otomatis (konfirmasi kunjungan).
     * Null bila tamu tidak mengisi email.
     */
    public function getMailtoUrlAttribute(): ?string
    {
        if (! $this->email) {
            return null;
        }

        $subject = 'Konfirmasi Kunjungan Tamu - PLN Nusantara Power';

        return 'mailto:' . $this->email . '?subject=' . rawurlencode($subject);
    }

    /**
     * Apakah tamu sudah check-in (dan belum check-out).
     */
    public function isCheckedIn(): bool
    {
        return $this->checked_in_at !== null && $this->checked_out_at === null;
    }

    /**
     * Durasi kunjungan dalam menit (null bila belum check-out).
     */
    public function durasiKunjungan(): ?int
    {
        if ($this->checked_in_at === null || $this->checked_out_at === null) {
            return null;
        }

        return (int) round($this->checked_in_at->diffInMinutes($this->checked_out_at));
    }

    /* =========================================================
       STATUS KUNJUNGAN — turunan dari check-in / check-out
       ========================================================= */

    /**
     * Apakah waktu kunjungan sudah berakhir — slot kunjungan berlangsung
     * satu jam sejak jam mulai (`tanggal_kunjungan`).
     */
    public function waktuKunjunganBerakhir(): bool
    {
        if ($this->tanggal_kunjungan === null) {
            return false;
        }

        return now()->greaterThanOrEqualTo($this->tanggal_kunjungan->copy()->addHour());
    }

    /**
     * Kunjungan sudah SELESAI — sudah check-out, atau kunjungan yang sudah
     * disetujui dan waktu kunjungannya sudah berakhir (otomatis selesai).
     */
    public function isSelesai(): bool
    {
        return $this->checked_out_at !== null
            || ($this->status_verifikasi === self::STATUS_DISETUJUI && $this->waktuKunjunganBerakhir());
    }

    /** Sedang BERKUNJUNG: sudah check-in, belum check-out, waktu belum habis. */
    public function isBerkunjung(): bool
    {
        return $this->checked_in_at !== null
            && $this->checked_out_at === null
            && ! $this->waktuKunjunganBerakhir();
    }

    /** Boleh check-in: kunjungan disetujui & belum pernah check-in/check-out. */
    public function canCheckin(): bool
    {
        return $this->status_verifikasi === self::STATUS_DISETUJUI
            && $this->checked_in_at === null
            && $this->checked_out_at === null;
    }

    /** Boleh check-out: SEDANG berkunjung (sudah check-in, belum check-out). */
    public function canCheckout(): bool
    {
        return $this->checked_in_at !== null && $this->checked_out_at === null;
    }

    /**
     * Snapshot state kunjungan — SATU sumber kebenaran untuk handler
     * check-in/check-out (payload JSON), modal daftar & halaman detail,
     * sehingga tampilan selalu sinkron dengan database.
     *
     * @return array{
     *   status: string, label: string, badge: string, badge_label: string,
     *   checkin: string|null, checkout: string|null,
     *   can_checkin: bool, can_checkout: bool, selesai: bool
     * }
     */
    public function kunjunganState(): array
    {
        $selesai   = $this->isSelesai();
        $berkunjung = $this->isBerkunjung();

        [$badge, $badgeLabel] = match (true) {
            $this->status_verifikasi === self::STATUS_DITOLAK  => ['ditolak', 'Dibatalkan'],
            $selesai                                            => ['selesai', 'Selesai'],
            $this->status_verifikasi === self::STATUS_DISETUJUI => ['disetujui', 'Disetujui'],
            default                                             => ['menunggu', 'Menunggu'],
        };

        $status = match (true) {
            $selesai   => self::KUNJUNGAN_SELESAI,
            $berkunjung => self::KUNJUNGAN_BERKUNJUNG,
            default     => self::KUNJUNGAN_BELUM,
        };

        $label = match (true) {
            $selesai                                            => 'Selesai',
            $berkunjung                                         => 'Berkunjung',
            $this->status_verifikasi === self::STATUS_DISETUJUI => 'Belum Check-In',
            default                                             => $this->verifikasi_label,
        };

        return [
            'status'       => $status,
            'label'        => $label,
            'badge'        => $badge,
            'badge_label'  => $badgeLabel,
            'checkin'      => $this->checked_in_at?->format('d M Y, H:i'),
            'checkout'     => $this->checked_out_at?->format('d M Y, H:i'),
            'can_checkin'  => $this->canCheckin(),
            'can_checkout' => $this->canCheckout(),
            'selesai'      => $selesai,
        ];
    }

    /* =========================================================
       QUERY SCOPES (filter halaman admin)
       ========================================================= */

    /**
     * Cari berdasarkan nama, instansi, atau NIK (contains).
     */
    public function scopeSearch($query, ?string $term)
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        return $query->where(function ($q) use ($term) {
            $q->where('nama', 'like', "%{$term}%")
              ->orWhere('instansi', 'like', "%{$term}%")
              ->orWhere('nik', 'like', "%{$term}%");
        });
    }

    /**
     * Filter rentang tanggal kunjungan (inklusif).
     */
    public function scopeTanggalAntara($query, ?string $dari, ?string $sampai)
    {
        if ($dari) {
            $query->whereDate('tanggal_kunjungan', '>=', $dari);
        }

        if ($sampai) {
            $query->whereDate('tanggal_kunjungan', '<=', $sampai);
        }

        return $query;
    }

    /**
     * Filter status gabungan untuk dropdown admin:
     * - "menunggu" / "disetujui" / "ditolak" → status verifikasi
     * - "berkunjung" (belum check-out & waktu belum habis) / "selesai"
     *   (sudah check-out atau waktu kunjungan sudah berakhir otomatis)
     *   → hanya di antara tamu yang sudah disetujui.
     */
    public function scopeStatus($query, ?string $status)
    {
        $batasWaktu = now()->subHour();

        return match ($status) {
            self::STATUS_MENUNGGU  => $query->where('status_verifikasi', self::STATUS_MENUNGGU),
            self::STATUS_DISETUJUI => $query->where('status_verifikasi', self::STATUS_DISETUJUI),
            self::STATUS_DITOLAK   => $query->where('status_verifikasi', self::STATUS_DITOLAK),
            'berkunjung' => $query->where('status_verifikasi', self::STATUS_DISETUJUI)
                ->whereNull('checked_out_at')
                ->where(function ($q) use ($batasWaktu) {
                    $q->whereNull('tanggal_kunjungan')
                      ->orWhere('tanggal_kunjungan', '>', $batasWaktu);
                }),
            'selesai' => $query->where('status_verifikasi', self::STATUS_DISETUJUI)
                ->where(function ($q) use ($batasWaktu) {
                    $q->whereNotNull('checked_out_at')
                      ->orWhere(function ($q2) use ($batasWaktu) {
                          $q2->whereNotNull('tanggal_kunjungan')
                             ->where('tanggal_kunjungan', '<=', $batasWaktu);
                      });
                }),
            default => $query,
        };
    }

}
