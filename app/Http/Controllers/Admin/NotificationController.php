<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * NotificationController — endpoint lonceng notifikasi topbar admin.
 *
 * poll():      JSON daftar notifikasi + jumlah belum dibaca.
 * read():      tandai SATU notifikasi (berdasarkan key) sudah dibaca.
 * readAll():   tandai seluruh notifikasi sudah dibaca.
 * seen():      alias lama mark-all (kompatibilitas endpoint).
 */
class NotificationController extends Controller
{
    public function __construct(protected NotificationService $notifications)
    {
    }

    public function poll(Request $request): JsonResponse
    {
        return response()->json($this->payload($this->notifications->build()));
    }

    public function read(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'key' => ['required', 'string', 'max:191'],
        ]);

        $unreadCount = $this->notifications->markRead($validated['key']);

        return response()->json([
            'ok'           => true,
            'unread_count' => $unreadCount,
        ]);
    }

    public function readAll(Request $request): JsonResponse
    {
        $this->notifications->markAllRead();

        // Kembalikan state terbaru setelah commit DB agar UI langsung sinkron
        // dengan status baca yang tersimpan (bukan angka statis 0).
        return response()->json(array_merge(
            ['ok' => true],
            $this->payload($this->notifications->build())
        ));
    }

    public function seen(Request $request): JsonResponse
    {
        $this->notifications->markTamuSeen();

        return response()->json(array_merge(
            ['ok' => true],
            $this->payload($this->notifications->build())
        ));
    }

    /**
     * Bentuk payload JSON standar untuk polling.
     *
     * @param  array<string, mixed>  $data
     */
    private function payload(array $data): array
    {
        return [
            'unread_count'   => $data['unread_count'],
            'new_tamu_count' => $data['new_tamu_count'] ?? 0,
            'draft_count'    => $data['draft_count'] ?? 0,
            'items'          => collect($data['items'])->map(fn (array $item) => [
                'key'    => $item['key'] ?? '',
                'type'   => $item['type'] ?? 'system',
                'text'   => $item['text'],
                'detail' => $item['detail'] ?? '',
                'url'    => $item['url'],
                'icon'   => $item['icon'],
                'tone'   => $item['tone'],
                'time'   => $item['time'],
                'unread' => $item['unread'],
            ])->values(),
            'latest_tamu_id' => $data['latest_tamu_id'],
            'seen_tamu_id'   => $data['seen_tamu_id'],
        ];
    }
}
