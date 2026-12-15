<?php

namespace App\Services;

use App\Models\AdminNotificationRead;
use App\Models\Announcement;
use App\Models\News;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * NotificationService — sumber tunggal notifikasi topbar admin.
 *
 * Notifikasi dibangun dari kondisi data terkini:
 * 1. Kunjungan tamu baru (nama tamu, pihak/tujuan yang dituju, waktu) →
 *    tautan Data Tamu. Status belum dibaca mengikuti penanda per-akun
 *    users.last_seen_tamu_id DAN status baca per-item.
 * 2. Konten draft berita / pengumuman yang menunggu publikasi →
 *    tautan Berita / Pengumuman.
 * 3. Aktivitas pengguna/sistem penting (pengguna baru ditambahkan,
 *    perubahan/peristiwa penting dari Log Aktivitas) → tautan Pengguna /
 *    Log Aktivitas.
 *
 * Status baca per item disimpan di admin_notification_reads per akun,
 * sehingga "mark as read" dan "Tandai semua dibaca" konsisten lintas
 * halaman, sesi, dan perangkat.
 */
class NotificationService
{
    /**
     * Penanda id tamu terakhir yang sudah dilihat user — kolom DB per-akun
     * (users.last_seen_tamu_id), dipertahankan untuk kompatibilitas.
     */
    public const SEEN_COLUMN = 'last_seen_tamu_id';

    /**
     * Key khusus di admin_notification_reads sebagai watermark
     * "tandai semua dibaca" per akun (read_at = waktu aksi).
     */
    public const READ_ALL_KEY = '__read_all__';

    /** Jumlah item per kategori yang diambil sebelum dipilih 4 terbaru. */
    private const LIMIT_TAMU = 6;
    private const LIMIT_DRAFT = 4;
    private const LIMIT_ACTIVITY = 4;

    /** Maksimal item yang ditampilkan di dropdown lonceng. */
    private const LIMIT_DISPLAY = 4;

    /** Notifikasi dibaca yang lebih tua dari ini tidak ditampilkan. */
    private const RETENTION_DAYS = 7;

    /** Event Log Aktivitas yang dianggap penting untuk notifikasi. */
    private const IMPORTANT_EVENTS = [
        'create', 'delete', 'publish', 'unpublish', 'approve', 'reject',
        'reset_password', 'password_reset', 'clear',
    ];

    /** Modul yang perubahannya dianggap penting untuk event "update". */
    private const IMPORTANT_UPDATE_MODULES = [
        'pengguna', 'role', 'roles', 'pengaturan', 'settings',
        'master_bidang', 'master_jabatan', 'hari_libur',
    ];

    /**
     * Ambil id tamu terakhir yang sudah dilihat user yang sedang login.
     */
    private function seenTamuId(): int
    {
        $user = auth()->user();

        if ($user === null || ! $user instanceof \App\Models\User) {
            return 0;
        }

        return (int) ($user->{self::SEEN_COLUMN} ?? 0);
    }

    /** Id akun login (0 bila tamu) — untuk key cache per user. */
    private function userId(): int
    {
        return (int) (auth()->id() ?? 0);
    }

    /**
     * Daftar notification_key yang sudah ditandai dibaca oleh akun login.
     *
     * @return array<int, string>
     */
    private function readKeys(): array
    {
        $userId = $this->userId();

        if ($userId === 0 || ! Schema::hasTable('admin_notification_reads')) {
            return [];
        }

        return AdminNotificationRead::query()
            ->where('user_id', $userId)
            ->where('notification_key', '!=', self::READ_ALL_KEY)
            ->pluck('notification_key')
            ->all();
    }

    /**
     * Waktu terakhir akun login melakukan "Tandai semua dibaca".
     * Notifikasi dengan timestamp <= watermark ini dianggap sudah dibaca.
     */
    private function readAllAt(): ?Carbon
    {
        $userId = $this->userId();

        if ($userId === 0 || ! Schema::hasTable('admin_notification_reads')) {
            return null;
        }

        $readAt = AdminNotificationRead::query()
            ->where('user_id', $userId)
            ->where('notification_key', self::READ_ALL_KEY)
            ->value('read_at');

        return $readAt !== null ? $this->parseDate($readAt) : null;
    }

    /**
     * Susun daftar notifikasi + jumlah belum dibaca.
     *
     * @return array{
     *   items: array<int, array{key: string, type: string, text: string, detail: string, url: string, icon: string, tone: string, time: string, unread: bool}>,
     *   unread_count: int,
     *   new_tamu_count: int,
     *   draft_count: int,
     *   latest_tamu_id: int|null,
     *   seen_tamu_id: int
     * }
     */
    public function build(): array
    {
        $items = [];
        $readKeys = array_flip($this->readKeys());
        $readAllAt = $this->readAllAt();

        // ============================================================
        // 1. KUNJUNGAN TAMU BARU
        // ============================================================
        $latestTamuId = (int) (Cache::get('admin.notifs.latest-tamu-id') ?? (int) DB::table('tamus')->max('id'));
        if ($latestTamuId > 0) {
            Cache::put('admin.notifs.latest-tamu-id', $latestTamuId, now()->addSeconds(10));
        }

        $seenTamuId = $this->seenTamuId();
        $newTamuCount = 0;
        $newTamuItems = [];

        if ($latestTamuId > $seenTamuId) {
            $tamuRows = DB::table('tamus')
                ->select([
                    'id', 'nama', 'instansi', 'tujuan_ditemui', 'orang_ditemui',
                    'jabatan_ditemui', 'tanggal_kunjungan', 'created_at',
                ])
                ->where('id', '>', $seenTamuId)
                ->orderByDesc('id')
                ->limit(self::LIMIT_TAMU)
                ->get();

            // Hitung total tamu belum dilihat (seluruhnya, bukan hanya yang
            // ditampilkan) lalu kurangi yang sudah ditandai dibaca per item.
            $totalTamuSinceSeen = (int) DB::table('tamus')->where('id', '>', $seenTamuId)->count();
            $readTamuCount = 0;
            foreach (array_keys($readKeys) as $readKey) {
                if (preg_match('/^tamu:(\d+)$/', (string) $readKey, $m) && (int) $m[1] > $seenTamuId) {
                    $readTamuCount++;
                }
            }
            $newTamuCount = max(0, $totalTamuSinceSeen - $readTamuCount);

            foreach ($tamuRows as $tamu) {
                $key = 'tamu:' . $tamu->id;
                $tamuAt = $this->parseDate($tamu->created_at ?? $tamu->tanggal_kunjungan ?? null);
                $afterReadAll = $readAllAt === null || $tamuAt === null || $tamuAt->gt($readAllAt);
                $unread = (int) $tamu->id > $seenTamuId
                    && ! isset($readKeys[$key])
                    && $afterReadAll;

                $pihak = trim((string) ($tamu->orang_ditemui ?? ''));
                $tujuan = trim((string) ($tamu->tujuan_ditemui ?? ''));
                if ($pihak !== '' && $tujuan !== '' && mb_strtolower($pihak) !== mb_strtolower($tujuan)) {
                    $tujuanLabel = $pihak . ' (' . $tujuan . ')';
                } else {
                    $tujuanLabel = $pihak !== '' ? $pihak : ($tujuan !== '' ? $tujuan : '—');
                }

                $detailParts = [];
                if (trim((string) ($tamu->instansi ?? '')) !== '') {
                    $detailParts[] = 'Instansi: ' . trim((string) $tamu->instansi);
                }
                if (trim((string) ($tamu->jabatan_ditemui ?? '')) !== '') {
                    $detailParts[] = trim((string) $tamu->jabatan_ditemui);
                }

                $newTamuItems[] = [
                    'key'     => $key,
                    'type'    => 'tamu',
                    'text'    => 'Tamu baru: ' . ($tamu->nama ?? '—') . ' — ' . $tujuanLabel,
                    'detail'  => implode(' · ', $detailParts),
                    'url'     => route('admin.tamu.index'),
                    'icon'    => 'fas fa-id-card',
                    'tone'    => 'blue',
                    'time'    => $this->formatTime($tamuAt),
                    'unread'  => $unread,
                    '_sort_at' => $tamuAt?->getTimestamp() ?? 0,
                ];
            }
        }

        $items = array_merge($items, $newTamuItems);

        // ============================================================
        // 2. KONTEN / DRAFT MENUNGGU PUBLIKASI
        // ============================================================
        $draftNewsCount = (int) Cache::remember('admin.notifs.draft-news', now()->addSeconds(10), fn () =>
            (int) DB::table('news')->where('is_published', false)->count()
        );
        $draftAnnouncementsCount = (int) Cache::remember('admin.notifs.draft-announcements', now()->addSeconds(10), fn () =>
            (int) DB::table('announcements')->where('is_published', false)->count()
        );
        $totalDraft = $draftNewsCount + $draftAnnouncementsCount;

        if ($totalDraft > 0) {
            try {
                $draftNews = News::query()
                    ->where('is_published', false)
                    ->orderByDesc('updated_at')
                    ->limit(self::LIMIT_DRAFT)
                    ->get();

                foreach ($draftNews as $news) {
                    $stamp = $news->updated_at?->timestamp ?? 0;
                    $key = 'draft:news:' . $news->id . ':' . $stamp;
                    $isRead = isset($readKeys[$key])
                        || ($readAllAt !== null && $news->updated_at !== null && $news->updated_at->lte($readAllAt));
                    $items[] = [
                        'key'      => $key,
                        'type'     => 'draft',
                        'text'     => 'Draft berita: ' . $news->title,
                        'detail'   => 'Menunggu publikasi',
                        'url'      => route('admin.news.index'),
                        'icon'     => 'fas fa-newspaper',
                        'tone'     => 'amber',
                        'time'     => $this->formatTime($news->updated_at),
                        'unread'   => ! $isRead,
                        '_sort_at' => $news->updated_at?->getTimestamp() ?? 0,
                    ];
                }

                $draftAnnouncements = Announcement::query()
                    ->where('is_published', false)
                    ->orderByDesc('updated_at')
                    ->limit(self::LIMIT_DRAFT)
                    ->get();

                foreach ($draftAnnouncements as $announcement) {
                    $stamp = $announcement->updated_at?->timestamp ?? 0;
                    $key = 'draft:announcement:' . $announcement->id . ':' . $stamp;
                    $isRead = isset($readKeys[$key])
                        || ($readAllAt !== null && $announcement->updated_at !== null && $announcement->updated_at->lte($readAllAt));
                    $items[] = [
                        'key'      => $key,
                        'type'     => 'draft',
                        'text'     => 'Draft pengumuman: ' . $announcement->title,
                        'detail'   => 'Menunggu publikasi',
                        'url'      => route('admin.announcements.index'),
                        'icon'     => 'fas fa-bullhorn',
                        'tone'     => 'amber',
                        'time'     => $this->formatTime($announcement->updated_at),
                        'unread'   => ! $isRead,
                        '_sort_at' => $announcement->updated_at?->getTimestamp() ?? 0,
                    ];
                }
            } catch (Throwable $e) {
                report($e);
            }
        }

        // ============================================================
        // 3. AKTIVITAS PENGGUNA / SISTEM PENTING
        // ============================================================
        try {
            $activityItems = $this->buildActivityItems($readKeys, $readAllAt);
            $items = array_merge($items, $activityItems);
        } catch (Throwable $e) {
            report($e);
        }

        // Buang notifikasi yang sudah dibaca DAN lebih tua dari 7 hari.
        $cutoff = now()->subDays(self::RETENTION_DAYS)->getTimestamp();
        $items = array_values(array_filter($items, function (array $item) use ($cutoff) {
            $sortAt = (int) ($item['_sort_at'] ?? 0);

            return $item['unread'] || $sortAt === 0 || $sortAt >= $cutoff;
        }));

        $unreadCount = 0;
        foreach ($items as $item) {
            if ($item['unread']) {
                $unreadCount++;
            }
        }

        // Tamu belum dibaca bisa lebih banyak dari item yang ditampilkan
        // (dropdown dibatasi). Badge tetap mencerminkan total nyata.
        $displayedUnreadTamu = 0;
        foreach ($newTamuItems as $item) {
            if ($item['unread']) {
                $displayedUnreadTamu++;
            }
        }
        $unreadCount += max(0, $newTamuCount - $displayedUnreadTamu);

        // Urutkan seluruh jenis notifikasi dari yang terbaru lalu tampilkan
        // maksimal 4 item agar dropdown tetap ringkas.
        usort($items, fn (array $a, array $b) => ((int) ($b['_sort_at'] ?? 0)) <=> ((int) ($a['_sort_at'] ?? 0)));
        $items = array_map(function (array $item) {
            unset($item['_sort_at']);

            return $item;
        }, array_slice($items, 0, self::LIMIT_DISPLAY));

        return [
            'items'          => $items,
            'unread_count'   => $unreadCount,
            'new_tamu_count' => $newTamuCount,
            'draft_count'    => $totalDraft,
            'latest_tamu_id' => $latestTamuId > 0 ? $latestTamuId : null,
            'seen_tamu_id'   => $seenTamuId,
        ];
    }

    /**
     * Notifikasi dari aktivitas pengguna/sistem penting (Log Aktivitas).
     *
     * @param  array<string, int>  $readKeys
     * @return array<int, array<string, mixed>>
     */
    private function buildActivityItems(array $readKeys, ?Carbon $readAllAt = null): array
    {
        $entries = ActivityLogger::readEntries(now()->subDays(7), null, null, 120);
        $items = [];
        $seenUserEvents = [];

        foreach ($entries as $entry) {
            if (count($items) >= self::LIMIT_ACTIVITY) {
                break;
            }

            $event = (string) ($entry['event_type'] ?? '');
            $module = (string) ($entry['module'] ?? '');
            $uuid = (string) ($entry['id'] ?? '');
            if ($uuid === '') {
                continue;
            }

            $isUserCreated = $module === 'pengguna' && $event === 'create';

            // Tamu baru sudah diwakili notifikasi kunjungan tamu.
            if ($module === 'tamu' && $event === 'create') {
                continue;
            }

            if (! $isUserCreated) {
                $isImportantEvent = in_array($event, self::IMPORTANT_EVENTS, true);
                $isImportantUpdate = $event === 'update'
                    && in_array($module, self::IMPORTANT_UPDATE_MODULES, true);

                if (! $isImportantEvent && ! $isImportantUpdate) {
                    continue;
                }
            }

            $description = trim((string) ($entry['description'] ?? ''));
            if ($description === '') {
                $description = trim(($entry['action_label'] ?? 'Aktivitas') . ' ' . ($entry['module_label'] ?? 'sistem'));
            }

            $key = 'activity:' . $uuid;
            $entryAt = $this->parseDate($entry['timestamp'] ?? null);
            $isRead = isset($readKeys[$key])
                || ($readAllAt !== null && $entryAt !== null && $entryAt->lte($readAllAt));

            if ($isUserCreated) {
                $subjectId = $entry['payload']['subject_id'] ?? null;
                if ($subjectId !== null) {
                    $seenUserEvents[] = (int) $subjectId;
                }

                $items[] = [
                    'key'      => $key,
                    'type'     => 'user',
                    'text'     => 'Pengguna baru ditambahkan: ' . ($description !== '' ? $description : 'akun pengguna baru'),
                    'detail'   => 'Aktor: ' . ($entry['actor_name'] ?? 'Sistem'),
                    'url'      => route('admin.users.index'),
                    'icon'     => 'fas fa-user-plus',
                    'tone'     => 'green',
                    'time'     => $this->formatTime($entryAt),
                    'unread'   => ! $isRead,
                    '_sort_at' => $entryAt?->getTimestamp() ?? 0,
                ];

                continue;
            }

            $detail = trim(($entry['module_label'] ?? '') . ' · ' . ($entry['actor_name'] ?? 'Sistem'), ' ·');

            $items[] = [
                'key'      => $key,
                'type'     => 'activity',
                'text'     => $description,
                'detail'   => $detail,
                'url'      => route('admin.activity-logs.index'),
                'icon'     => $entry['action_icon'] ?? 'fas fa-clipboard-list',
                'tone'     => 'blue',
                'time'     => $this->formatTime($entryAt),
                'unread'   => ! $isRead,
                '_sort_at' => $entryAt?->getTimestamp() ?? 0,
            ];
        }

        return $items;
    }

    private function parseDate(mixed $value): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            return $value instanceof Carbon
                ? $value->copy()
                : Carbon::parse((string) $value)->setTimezone(config('app.timezone', 'UTC'));
        } catch (Throwable) {
            return null;
        }
    }

    private function formatTime(?Carbon $date): string
    {
        if ($date === null) {
            return 'baru saja';
        }

        try {
            return $date->copy()->locale('id')->translatedFormat('d M Y, H:i');
        } catch (Throwable) {
            return $date->format('d M Y, H:i');
        }
    }

    /**
     * Tandai SATU notifikasi sudah dibaca untuk akun yang sedang login.
     * Mengembalikan jumlah belum dibaca terbaru.
     */
    public function markRead(string $key): int
    {
        $userId = $this->userId();
        $key = trim($key);

        if ($userId === 0 || $key === '' || ! Schema::hasTable('admin_notification_reads')) {
            return $this->build()['unread_count'];
        }

        AdminNotificationRead::query()->updateOrCreate(
            ['user_id' => $userId, 'notification_key' => $key],
            ['read_at' => now()]
        );

        return $this->build()['unread_count'];
    }

    /**
     * Tandai seluruh notifikasi saat ini sudah dibaca untuk akun login.
     * Sekaligus memajukan users.last_seen_tamu_id (kompatibilitas perilaku
     * lama: seluruh tamu dianggap sudah dilihat).
     */
    public function markAllRead(): void
    {
        $user = auth()->user();
        $userId = $this->userId();

        if ($userId === 0 || $user === null || ! $user instanceof \App\Models\User) {
            return;
        }

        $data = $this->build();
        $now = now();

        DB::transaction(function () use ($userId, $user, $data, $now) {
            if (Schema::hasTable('admin_notification_reads')) {
                // Watermark: semua notifikasi dengan timestamp <= $now dianggap
                // dibaca, termasuk item yang tidak ikut terbatas di dropdown.
                AdminNotificationRead::query()->updateOrCreate(
                    ['user_id' => $userId, 'notification_key' => self::READ_ALL_KEY],
                    ['read_at' => $now]
                );

                foreach ($data['items'] as $item) {
                    AdminNotificationRead::query()->updateOrCreate(
                        ['user_id' => $userId, 'notification_key' => $item['key']],
                        ['read_at' => $now]
                    );
                }
            }

            $latestId = (int) DB::table('tamus')->max('id');
            $user->forceFill([self::SEEN_COLUMN => $latestId])->save();
        });
    }

    /**
     * Alias lama: tandai seluruh tamu sudah dilihat (dipanggil endpoint
     * /notifications/seen). Kini juga menandai seluruh notifikasi dibaca.
     */
    public function markTamuSeen(): void
    {
        $this->markAllRead();
    }
}
