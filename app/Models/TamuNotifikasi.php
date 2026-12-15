<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * TamuNotifikasi — pemberitahuan kunjungan tamu untuk satu akun
 * karyawan (Portal Karyawan).
 *
 * Dibuat otomatis oleh TamuObserver saat data tamu baru dicatat dan
 * tamu tersebut menunjuk akun karyawan (relasi orang_ditemui_user_id,
 * kecocokan nama, atau unit tujuan).
 */
class TamuNotifikasi extends Model
{
    protected $table = 'tamu_notifikasis';

    protected $fillable = [
        'user_id',
        'tamu_id',
        'read_at',
    ];

    protected $casts = [
        'read_at' => 'datetime',
    ];

    /** Akun karyawan penerima notifikasi. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Data kunjungan tamu yang diberitahukan. */
    public function tamu(): BelongsTo
    {
        return $this->belongsTo(Tamu::class, 'tamu_id');
    }

    /** Notifikasi yang belum dibaca. */
    public function scopeBelumDibaca($query)
    {
        return $query->whereNull('read_at');
    }

    /** Tandai notifikasi ini sudah dibaca (idempoten). */
    public function tandaiDibaca(): void
    {
        if ($this->read_at === null) {
            $this->forceFill(['read_at' => now()])->save();
        }
    }
}
