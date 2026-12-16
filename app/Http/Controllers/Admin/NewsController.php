<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\ActivityLogger;
use App\Models\News;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class NewsController extends Controller
{
    public function index(Request $request)
    {
        // Parameter ?search= dari pencarian dashboard/topbar — cocokkan
        // di kolom terindeks `title`; kolom panjang (`content`) hanya
        // disentuh jika ada karakter di luar wildcard LIKE ('%', '_', '\\').
        $search = trim((string) $request->query('search', ''));

        $news = News::query()
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($w) use ($search) {
                    $w->where('title', 'like', '%' . $search . '%');

                    if (! preg_match('/[\\%_]/u', $search)) {
                        $w->orWhere('content', 'like', '%' . $search . '%');
                    }
                });
            })
            ->latest()
            ->paginate(12)
            ->withQueryString();

        return view('admin.news.index', compact('news', 'search'));
    }

    public function create()
    {
        return view('admin.news.form', [
            'news' => null,
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'title'     => ['required', 'string', 'max:255', new \App\Rules\SafeText()],
            'category'  => ['required', 'in:umum,teknis,kegiatan,kepegawaian'],
            'target_publication' => ['nullable', 'in:' . implode(',', News::TARGETS)],
            'excerpt'   => ['required', 'string', 'max:1000', new \App\Rules\SafeText()],
            'content'   => ['nullable', 'string', 'max:50000', new \App\Rules\SafeText()],
            'image'     => ['required', 'image', 'max:5120'],
            'author'    => ['nullable', 'string', 'max:255', new \App\Rules\PersonName()],
            'is_published' => ['nullable', 'boolean'],
        ], [
            'target_publication.required' => 'Target publikasi wajib dipilih.',
            'target_publication.in'       => 'Target publikasi tidak valid.',
        ]);

        $imagePath = $request->file('image')?->store('news', 'public');

        $validated['slug'] = News::generateSlug($validated['title']);
        $validated['image'] = $imagePath;
        $validated['is_published'] = !empty($validated['is_published']);
        $validated['author_user_id'] = auth()->id();
        // Default "Semua (Publik & Portal)" bila tidak dipilih.
        $validated['target_publication'] = $validated['target_publication'] ?? 'all';

        if ($validated['is_published']) {
            $validated['published_at'] = now();
        }

        $news = News::create($validated);

        ActivityLogger::log('create', null, [
            'module'      => 'berita',
            'description' => "membuat berita \"{$news->title}\"",
            'subject'     => $news,
        ]);

        return redirect()->route('admin.news.index')
            ->with('success', 'Berita berhasil dibuat.');
    }

    public function show(News $news)
    {
        return view('admin.news.show', compact('news'));
    }

    public function edit(News $news)
    {
        return view('admin.news.form', compact('news'));
    }

    public function update(Request $request, News $news)
    {
        $validated = $request->validate([
            'title'     => ['required', 'string', 'max:255', new \App\Rules\SafeText()],
            'category'  => ['required', 'in:umum,teknis,kegiatan,kepegawaian'],
            'target_publication' => ['nullable', 'in:' . implode(',', News::TARGETS)],
            'excerpt'   => ['required', 'string', 'max:1000', new \App\Rules\SafeText()],
            'content'   => ['nullable', 'string', 'max:50000', new \App\Rules\SafeText()],
            'image'     => ['nullable', 'image', 'max:5120'],
            'author'    => ['nullable', 'string', 'max:255', new \App\Rules\PersonName()],
            'is_published' => ['nullable', 'boolean'],
        ], [
            'target_publication.required' => 'Target publikasi wajib dipilih.',
            'target_publication.in'       => 'Target publikasi tidak valid.',
        ]);

        if ($request->hasFile('image')) {
            if ($news->image) {
                Storage::disk('public')->delete($news->image);
            }
            $validated['image'] = $request->file('image')->store('news', 'public');
        }

        $validated['is_published'] = !empty($validated['is_published']);

        // Auto update slug hanya jika judul berubah
        if ($news->title !== $validated['title']) {
            $validated['slug'] = News::generateSlug($validated['title']);
        }

        if ($validated['is_published'] && !$news->is_published) {
            $validated['published_at'] = now();
        }

        $news->update($validated);

        ActivityLogger::log('update', null, [
            'module'      => 'berita',
            'description' => "mengubah berita \"{$news->title}\"",
            'subject'     => $news,
        ]);

        return redirect()->route('admin.news.index')
            ->with('success', 'Berita berhasil diperbarui.');
    }

    public function destroy(News $news)
    {
        if ($news->image) {
            Storage::disk('public')->delete($news->image);
        }

        ActivityLogger::log('delete', null, [
            'module'      => 'berita',
            'description' => "menghapus berita \"{$news->title}\"",
            'subject'     => $news,
        ]);

        $news->delete();

        return redirect()->route('admin.news.index')
            ->with('success', 'Berita berhasil dihapus.');
    }

    public function togglePublish(News $news)
    {
        $published = $news->is_published ? false : true;

        $news->update([
            'is_published' => $published,
            'published_at' => $published ? now() : null,
        ]);

        ActivityLogger::log($published ? 'publish' : 'unpublish', null, [
            'module'      => 'berita',
            'description' => ($published ? 'memublikasikan berita "' : 'menarik berita "') . $news->title . '"',
            'subject'     => $news,
        ]);

        return back()
            ->with('success', $published
                ? 'Berita berhasil dipublikasikan.'
                : 'Berita ditarik dari publikasi.');
    }
}
