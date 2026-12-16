<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * TamuNotifikasi — pemberitahuan lonceng Portal Karyawan untuk satu
 * akun (kunjungan tamu, berita, pengumuman, dan link kerja).
 *
 * Nama tabel/model dipertahankan dari fitur notifikasi kunjungan tamu
 * agar data lama tetap kompatibel; jenis notifikasi dibedakan lewat
 * kolom `type` dan referensi `source_type`/`source_id`.
 */
class TamuNotifikasi extends Model
{
    public const TYPE_TAMU = 'tamu';
    public const TYPE_BERITA = 'berita';
    public const TYPE_PENGUMUMAN = 'pengumuman';
    public const TYPE_LINK = 'link';

    protected $table = 'tamu_notifikasis';

    protected $fillable = [
        'user_id',
        'tamu_id',
        'type',
        'source_type',
        'source_id',
        'title',
        'body',
        'url',
        'read_at',
    ];

    protected $casts = [
        'source_id' => 'integer',
        'read_at' => 'datetime',
    ];

    /** Akun karyawan penerima notifikasi. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Data kunjungan tamu yang diberitahukan (khusus type=tamu). */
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
