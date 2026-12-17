<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\ScopesToDepartment;
use App\Http\Controllers\Controller;
use App\Models\Bidang;
use App\Models\Department;
use App\Services\ActivityLogger;
use App\Models\Announcement;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AnnouncementController extends Controller
{
    use ScopesToDepartment;

    public function index()
    {
        // Read: Admin Bidang hanya melihat pengumuman bidangnya + global (NULL).
        $query = Announcement::query();

        if ($this->scopedDepartment() !== null) {
            $query->where(function ($q) {
                $q->where('department_id', \App\Models\Department::byCode($this->scopedDepartment())?->id)
                  ->orWhereNull('department_id');
            });
        }

        $announcements = $query->latest('published_at')
            ->latest('created_at')
            ->paginate(12);

        return view('admin.announcements.index', compact('announcements'));
    }

    public function create()
    {
        return view('admin.announcements.form', array_merge([
            'announcement' => null,
        ], $this->formContext()));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'title'        => ['required', 'string', 'max:255', new \App\Rules\SafeText()],
            'category'     => ['required', 'in:umum,teknis,kepegawaian,keuangan,layanan'],
            'target_publication' => ['nullable', 'in:' . implode(',', Announcement::TARGETS)],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'bidang_id' => ['nullable', 'integer', 'exists:bidangs,id'],
            'target_audience' => ['nullable', 'in:umum,bidang'],
            'excerpt'      => ['required', 'string', 'max:1000', new \App\Rules\SafeText()],
            'content'      => ['nullable', 'string', 'max:50000', new \App\Rules\SafeText()],
            'is_published' => ['nullable', 'boolean'],
        ], [
            'target_publication.in'       => 'Target publikasi tidak valid.',
        ]);

        $validated['slug'] = Announcement::generateSlug($validated['title']);
        // Default "Semua (Publik & Portal)" bila tidak dipilih.
        $validated['target_publication'] = $validated['target_publication'] ?? 'all';
        $validated['is_published'] = !empty($validated['is_published']);
        $validated['author_user_id'] = auth()->id();

        // Dynamic Data Scoping: Admin Bidang → pengumuman otomatis dimiliki
        // bidangnya (input form tidak dipercaya). Super Admin → global (NULL)
        // atau bidang pilihannya dari MASTER BIDANG (bidang_id).
        [$validated['bidang_id'], $validated['department_id']] = $this->resolveTargetForCreate($request);

        if ($validated['is_published']) {
            $validated['published_at'] = now();
        }

        $announcement = Announcement::create($validated);

        ActivityLogger::log('create', null, [
            'module'      => 'pengumuman',
            'description' => "membuat pengumuman \"{$announcement->title}\"",
            'subject'     => $announcement,
        ]);

        return redirect()->route('admin.announcements.index')
            ->with('success', 'Pengumuman berhasil dibuat.');
    }

    public function show(Announcement $announcement)
    {
        Gate::authorize('announcements.view');

        // Guard data-level: pengumuman bidang lain → 403 (bukan 404).
        $this->authorizeAnnouncementAccess($announcement);

        return view('admin.announcements.show', compact('announcement'));
    }

    public function edit(Announcement $announcement)
    {
        // Delete/Edit Guard: blokir pengumuman milik bidang lain.
        $this->authorizeAnnouncementAccess($announcement);

        return view('admin.announcements.form', array_merge(
            ['announcement' => $announcement],
            $this->formContext()
        ));
    }

    public function update(Request $request, Announcement $announcement)
    {
        $this->authorizeAnnouncementAccess($announcement);

        $validated = $request->validate([
            'title'        => ['required', 'string', 'max:255', new \App\Rules\SafeText()],
            'category'     => ['required', 'in:umum,teknis,kepegawaian,keuangan,layanan'],
            'target_publication' => ['nullable', 'in:' . implode(',', Announcement::TARGETS)],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'bidang_id' => ['nullable', 'integer', 'exists:bidangs,id'],
            'target_audience' => ['nullable', 'in:umum,bidang'],
            'excerpt'      => ['required', 'string', 'max:1000', new \App\Rules\SafeText()],
            'content'      => ['nullable', 'string', 'max:50000', new \App\Rules\SafeText()],
            'is_published' => ['nullable', 'boolean'],
        ], [
            'target_publication.in'       => 'Target publikasi tidak valid.',
        ]);

        $validated['is_published'] = !empty($validated['is_published']);
        // Default "Semua (Publik & Portal)" bila tidak dipilih.
        $validated['target_publication'] = $validated['target_publication'] ?? 'all';

        // Pemilik bidang tidak berubah saat update: Admin Bidang terkunci
        // di bidangnya; Super Admin mempertahankan pemilik lama.
        $validated['bidang_id'] = $announcement->bidang_id;
        $validated['department_id'] = $announcement->department_id;

        // Auto update slug hanya jika judul berubah
        if ($announcement->title !== $validated['title']) {
            $validated['slug'] = Announcement::generateSlug($validated['title']);
        }

        if ($validated['is_published'] && !$announcement->is_published) {
            $validated['published_at'] = now();
        }

        $announcement->update($validated);

        ActivityLogger::log('update', null, [
            'module'      => 'pengumuman',
            'description' => "mengubah pengumuman \"{$announcement->title}\"",
            'subject'     => $announcement,
        ]);

        return redirect()->route('admin.announcements.index')
            ->with('success', 'Pengumuman berhasil diperbarui.');
    }

    public function destroy(Announcement $announcement)
    {
        $this->authorizeAnnouncementAccess($announcement);

        ActivityLogger::log('delete', null, [
            'module'      => 'pengumuman',
            'description' => "menghapus pengumuman \"{$announcement->title}\"",
            'subject'     => $announcement,
        ]);

        $announcement->delete();

        return redirect()->route('admin.announcements.index')
            ->with('success', 'Pengumuman berhasil dihapus.');
    }

    public function togglePublish(Announcement $announcement)
    {
        $this->authorizeAnnouncementAccess($announcement);

        $published = $announcement->is_published ? false : true;

        $announcement->update([
            'is_published' => $published,
            'published_at' => $published ? now() : null,
        ]);

        ActivityLogger::log($published ? 'publish' : 'unpublish', null, [
            'module'      => 'pengumuman',
            'description' => ($published ? 'memublikasikan pengumuman "' : 'menarik pengumuman "') . $announcement->title . '"',
            'subject'     => $announcement,
        ]);

        return back()
            ->with('success', $published
                ? 'Pengumuman berhasil dipublikasikan.'
                : 'Pengumuman ditarik dari publikasi.');
    }

    /* =========================================================
       RBAC — ADMIN DELEGASI PER BIDANG
       ========================================================= */

    /**
     * Guard edit/update/delete/publish: Super Admin bebas; Admin Bidang
     * hanya boleh menyentuh pengumuman bidangnya sendiri atau global (NULL).
     */
    private function authorizeAnnouncementAccess(Announcement $announcement): void
    {
        $user = auth()->user();

        if ($user === null || $user->bypassesDataScoping()) {
            return;
        }

        $department = $this->scopedDepartment();
        $boundBidang = $user->bidang_id !== null ? Bidang::query()->find($user->bidang_id) : null;

        if ($department === null && $boundBidang === null) {
            return;
        }

        // Global (tanpa pemilik bidang) boleh dikelola semua admin bidang.
        if ($announcement->department_id === null && $announcement->bidang_id === null) {
            return;
        }

        $ownerId = $department !== null ? Department::byCode($department)?->id : null;

        if ($boundBidang !== null && $announcement->bidang_id !== null
            && in_array((int) $announcement->bidang_id, $boundBidang->accessScopeIds(), true)) {
            return;
        }

        if ($announcement->bidang_id === null && $ownerId !== null
            && $announcement->department_id === $ownerId) {
            return;
        }

        if ($boundBidang === null && $ownerId !== null && $announcement->department_id === $ownerId) {
            return;
        }

        abort(403, 'Pengumuman ini milik bidang lain — Anda hanya dapat mengelola pengumuman Bidang '
            . ($boundBidang?->nama
                ?? ($department !== null ? (User::DEPARTMENTS[$department] ?? $department) : 'Anda')) . '.');
    }

    /**
     * Target bidang saat create (Master Bidang + turunan legacy):
     * - Admin Bidang / karyawan terikat → radio "Target Pembaca":
     *   'umum' = global (NULL), 'bidang' = bidang master miliknya
     *   (fallback legacy department bila akun belum punya bidang_id).
     * - Super Admin → input bidang_id dari Master Bidang (nullable =
     *   global); department_id legacy diturunkan dari bidang terpilih.
     *
     * @return array{0: ?int, 1: ?int}
     */
    private function resolveTargetForCreate(Request $request): array
    {
        $user = auth()->user();
        $department = $this->scopedDepartment();
        $boundBidang = $user !== null && ! $user->bypassesDataScoping() && $user->bidang_id !== null
            ? Bidang::query()->find($user->bidang_id)
            : null;

        if ($department !== null || $boundBidang !== null) {
            if ($request->input('target_audience') === 'umum') {
                return [null, null];
            }

            if ($boundBidang !== null) {
                return [(int) $boundBidang->id, $this->departmentIdForBidang($boundBidang)];
            }

            return [null, Department::byCode($department)?->id];
        }

        $requestedBidang = (int) $request->input('bidang_id', 0);

        if ($requestedBidang > 0) {
            $bidang = Bidang::query()->find($requestedBidang);

            if ($bidang !== null) {
                return [(int) $bidang->id, $this->departmentIdForBidang($bidang)];
            }
        }

        $requested = (int) $request->input('department_id', 0);

        return [null, $requested > 0 ? $requested : null];
    }

    private function departmentIdForBidang(Bidang $bidang): ?int
    {
        $code = $bidang->departmentCode();

        return $code !== null ? Department::byCode($code)?->id : null;
    }

    /**
     * Konteks form: opsi bidang dari MASTER BIDANG; Admin Bidang
     * mendapat bidang terkunci sesuai pengikatan akunnya.
     *
     * @return array<string, mixed>
     */
    private function formContext(): array
    {
        $user = auth()->user();
        $bound = $this->scopedDepartment();
        $boundBidang = $user !== null && ! $user->bypassesDataScoping() && $user->bidang_id !== null
            ? Bidang::query()->find($user->bidang_id)
            : null;

        $bidangOptions = Bidang::treeOrdered()
            ->map(fn (array $row) => [
                'id'    => (int) $row['node']->id,
                'nama'  => $row['node']->nama,
                'depth' => (int) $row['depth'],
            ])
            ->values();

        if ($boundBidang !== null) {
            $allowed = $boundBidang->accessScopeIds();
            $bidangOptions = $bidangOptions
                ->filter(fn (array $option) => in_array($option['id'], $allowed, true))
                ->values();
        }

        $lockedLabel = $boundBidang?->nama
            ?? ($bound !== null ? (User::DEPARTMENTS[$bound] ?? $bound) : null);

        return [
            'departments'      => $bound !== null ? array_intersect_key(User::DEPARTMENTS, [$bound => true]) : User::DEPARTMENTS,
            'bidangOptions'    => $bidangOptions,
            'lockedDepartment' => $bound,
            'lockedBidang'     => $boundBidang,
            'lockedLabel'      => $lockedLabel,
        ];
    }
}
