<?php

namespace App\Http\Controllers\Karyawan;

use App\Http\Controllers\Concerns\ScopesToDepartment;
use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Models\Bidang;
use App\Models\Department;
use App\Services\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Pengelolaan Pengumuman dari KONTEKS PORTAL KARYAWAN.
 *
 * Logic/backend (validasi, scoping bidang, guard 403 lintas bidang)
 * mengikuti Admin\AnnouncementController — perbedaannya hanya pada
 * tampilan: view `karyawan.announcements.*` yang memakai layout
 * Portal Karyawan (layouts.karyawan), bukan layout Admin.
 */
class AnnouncementController extends Controller
{
    use ScopesToDepartment;

    public function index()
    {
        Gate::authorize('announcements.view');

        // Global scope ScopedToUserDepartment otomatis menyaring:
        // Admin Bidang → pengumuman bidangnya + global (NULL).
        $announcements = Announcement::query()
            ->latest('published_at')
            ->latest('created_at')
            ->paginate(12);

        return view('karyawan.announcements.index', compact('announcements'));
    }

    public function create()
    {
        Gate::authorize('announcements.create');

        return view('karyawan.announcements.form', array_merge([
            'announcement' => null,
        ], $this->formContext()));
    }

    public function store(Request $request)
    {
        Gate::authorize('announcements.create');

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
            'target_publication.in' => 'Target publikasi tidak valid.',
        ]);

        $validated['slug'] = Announcement::generateSlug($validated['title']);
        // Default "Semua (Publik & Portal)" bila tidak dipilih.
        $validated['target_publication'] = $validated['target_publication'] ?? 'all';
        $validated['is_published'] = !empty($validated['is_published']);
        $validated['author_user_id'] = auth()->id();

        // Data Scoping: karyawan terikat bidang → pengumuman "Khusus Bidang"
        // otomatis dimiliki bidangnya (input form tidak dipercaya);
        // "Semua Karyawan (Umum)" → global (NULL).
        [$validated['bidang_id'], $validated['department_id']] = $this->resolveTargetForCreate($request);

        if ($validated['is_published']) {
            $validated['published_at'] = now();
        }

        $announcement = Announcement::create($validated);

        ActivityLogger::log('create', null, [
            'module'      => 'pengumuman',
            'description' => "membuat pengumuman \"{$announcement->title}\" (Portal Karyawan)",
            'subject'     => $announcement,
        ]);

        return redirect()->route('karyawan.announcements.index')
            ->with('success', 'Pengumuman berhasil dibuat.');
    }

    public function show(Announcement $announcement)
    {
        Gate::authorize('announcements.view');

        // Guard data-level: pengumuman bidang lain → 403 (bukan 404).
        $this->authorizeAnnouncementAccess($announcement);

        return view('karyawan.announcements.show', compact('announcement'));
    }

    public function edit(Announcement $announcement)
    {
        Gate::authorize('announcements.edit');

        // Delete/Edit Guard: blokir pengumuman milik bidang lain (403).
        $this->authorizeAnnouncementAccess($announcement);

        return view('karyawan.announcements.form', array_merge(
            ['announcement' => $announcement],
            $this->formContext()
        ));
    }

    public function update(Request $request, Announcement $announcement)
    {
        Gate::authorize('announcements.edit');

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
            'target_publication.in' => 'Target publikasi tidak valid.',
        ]);

        $validated['is_published'] = !empty($validated['is_published']);
        $validated['target_publication'] = $validated['target_publication'] ?? 'all';

        // Pemilik bidang tidak berubah saat update.
        $validated['bidang_id'] = $announcement->bidang_id;
        $validated['department_id'] = $announcement->department_id;

        // Auto update slug hanya jika judul berubah.
        if ($announcement->title !== $validated['title']) {
            $validated['slug'] = Announcement::generateSlug($validated['title']);
        }

        if ($validated['is_published'] && !$announcement->is_published) {
            $validated['published_at'] = now();
        }

        $announcement->update($validated);

        ActivityLogger::log('update', null, [
            'module'      => 'pengumuman',
            'description' => "mengubah pengumuman \"{$announcement->title}\" (Portal Karyawan)",
            'subject'     => $announcement,
        ]);

        return redirect()->route('karyawan.announcements.index')
            ->with('success', 'Pengumuman berhasil diperbarui.');
    }

    public function destroy(Announcement $announcement)
    {
        Gate::authorize('announcements.delete');

        $this->authorizeAnnouncementAccess($announcement);

        ActivityLogger::log('delete', null, [
            'module'      => 'pengumuman',
            'description' => "menghapus pengumuman \"{$announcement->title}\" (Portal Karyawan)",
            'subject'     => $announcement,
        ]);

        $announcement->delete();

        return redirect()->route('karyawan.announcements.index')
            ->with('success', 'Pengumuman berhasil dihapus.');
    }

    public function togglePublish(Announcement $announcement)
    {
        Gate::authorize('announcements.publish');

        $this->authorizeAnnouncementAccess($announcement);

        $published = $announcement->is_published ? false : true;

        $announcement->update([
            'is_published' => $published,
            'published_at' => $published ? now() : null,
        ]);

        ActivityLogger::log($published ? 'publish' : 'unpublish', null, [
            'module'      => 'pengumuman',
            'description' => ($published ? 'memublikasikan pengumuman "' : 'menarik pengumuman "') . $announcement->title . '" (Portal Karyawan)',
            'subject'     => $announcement,
        ]);

        return back()
            ->with('success', $published
                ? 'Pengumuman berhasil dipublikasikan.'
                : 'Pengumuman ditarik dari publikasi.');
    }

    /* =========================================================
       RBAC — SCOPING PER BIDANG (sama dengan Admin)
       ========================================================= */

    /**
     * Guard edit/update/delete/publish: pengumuman bidang lain → 403.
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

        abort(403, 'Pengumuman ini milik bidang lain — Anda hanya dapat mengelola pengumuman bidang Anda.');
    }

    /**
     * Target bidang saat create (konteks karyawan):
     * - Terikat bidang (legacy/Master Bidang) → radio "Target Pembaca":
     *   'umum' = global (NULL), 'bidang' = bidang master miliknya
     *   (fallback legacy department bila akun belum punya bidang_id).
     * - Tanpa pengikatan → global (NULL).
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

        if ($department === null && $boundBidang === null) {
            return [null, null];
        }

        if ($request->input('target_audience') === 'umum') {
            return [null, null];
        }

        if ($boundBidang !== null) {
            $code = $boundBidang->departmentCode();
            $deptId = $code !== null ? Department::byCode($code)?->id : null;

            return [(int) $boundBidang->id, $deptId];
        }

        return [null, Department::byCode($department)?->id];
    }

    /**
     * Konteks form: karyawan terikat bidang → target bidang terkunci
     * sesuai data Master Bidang / legacy bidangnya.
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

        $lockedLabel = $boundBidang?->nama
            ?? ($bound !== null ? (\App\Models\User::DEPARTMENTS[$bound] ?? $bound) : null);

        return [
            'departments'      => $bound !== null ? array_intersect_key(\App\Models\User::DEPARTMENTS, [$bound => true]) : [],
            'lockedDepartment' => $bound,
            'lockedBidang'     => $boundBidang,
            'lockedLabel'      => $lockedLabel,
        ];
    }
}
