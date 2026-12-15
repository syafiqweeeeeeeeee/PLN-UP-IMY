<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Status baca satu notifikasi topbar admin untuk satu akun.
 *
 * notification_key mengidentifikasi item secara stabil, misalnya:
 * - tamu:12
 * - draft:news:3:<updated_at>
 * - activity:<uuid>
 */
class AdminNotificationRead extends Model
{
    protected $table = 'admin_notification_reads';

    protected $fillable = [
        'user_id',
        'notification_key',
        'read_at',
    ];

    protected $casts = [
        'read_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
