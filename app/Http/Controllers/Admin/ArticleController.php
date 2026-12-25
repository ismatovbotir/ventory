<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Article;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Articles of the public site: the super admin writes, publishes and removes them. */
class ArticleController extends Controller
{
    public function index(): View
    {
        return view('admin.articles.index', ['articles' => Article::latest()->paginate(30)]);
    }

    public function create(): View
    {
        return view('admin.articles.form', ['article' => new Article(['locale' => 'uz'])]);
    }

    public function store(Request $request): RedirectResponse
    {
        return $this->save($request, new Article);
    }

    public function edit(Article $article): View
    {
        return view('admin.articles.form', ['article' => $article]);
    }

    public function update(Request $request, Article $article): RedirectResponse
    {
        return $this->save($request, $article);
    }

    public function destroy(Article $article): RedirectResponse
    {
        $article->delete();

        return redirect()->route('admin.articles.index')->with('status', __('Article deleted.'));
    }

    private function save(Request $request, Article $article): RedirectResponse
    {
        $data = $request->validate([
            'locale' => ['required', Rule::in(Article::LOCALES)],
            'title' => ['required', 'string', 'max:200'],
            'summary' => ['nullable', 'string', 'max:500'],
            'body' => ['required', 'string', 'max:60000'],
            // SVG is refused: it can carry scripts.
            'cover' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'remove_cover' => ['nullable', 'boolean'],
            'published' => ['nullable', 'boolean'],
        ]);

        $old = $article->cover;
        $article->fill(['locale' => $data['locale'], 'title' => $data['title'], 'summary' => $data['summary'] ?? null, 'body' => $data['body']]);
        // The link stays the same once an article is published, so links to it keep working.
        if (! $article->exists || ! $article->published_at) {
            $article->slug = Article::slugFor($data['title'], $article->id);
        }
        if ($request->hasFile('cover')) {
            $article->cover = $request->file('cover')->store('articles', 'public');
        } elseif ($request->boolean('remove_cover')) {
            $article->cover = null;
        }
        $article->published_at = $request->boolean('published') ? ($article->published_at ?? now()) : null;
        $article->user_id ??= $request->user()->id;
        $article->save();
        if ($old && $old !== $article->cover) {
            Storage::disk('public')->delete($old);
        }

        return redirect()->route('admin.articles.edit', $article)->with('status', __('Article saved.'));
    }
}
