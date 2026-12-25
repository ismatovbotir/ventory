<?php

namespace App\Http\Controllers;

use App\Models\Article;
use App\Models\Holding;
use App\Services\OfferService;
use App\Support\Seo;
use Illuminate\Http\Response;

/** robots.txt, sitemap.xml and llms.txt of the public site (App\Support\Seo). Only what a guest may see. */
class SeoController extends Controller
{
    public function robots(): Response
    {
        return response(Seo::robots(), 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    public function sitemap(OfferService $offers): Response
    {
        abort_unless(Seo::indexed(), 404);
        $pages = collect(['site.home', 'site.market', 'site.sellers', 'open-tenders.index', 'site.articles', 'site.contacts'])
            ->map(fn ($name) => ['url' => route($name), 'languages' => true, 'changed' => null]);
        $sellers = Holding::query()->visible()->approvedFor('sells')->pluck('id')
            ->map(fn ($id) => ['url' => route('site.seller', $id), 'languages' => true, 'changed' => null]);
        $tenders = $offers->published()->pluck('id')
            ->map(fn ($id) => ['url' => route('open-tenders.show', $id), 'languages' => true, 'changed' => null]);
        $articles = Article::published()->latest('published_at')->get(['slug', 'updated_at'])
            ->map(fn ($a) => ['url' => route('site.article', $a->slug), 'languages' => false, 'changed' => $a->updated_at?->toDateString()]);

        return response()->view('site.sitemap', ['pages' => $pages->concat($sellers)->concat($tenders)->concat($articles)])
            ->header('Content-Type', 'application/xml; charset=UTF-8');
    }

    /** A plain-text summary for AI assistants (llmstxt.org), in English: what Ventory is and where to read more. */
    public function llms(): Response
    {
        abort_unless(Seo::aiAllowed(), 404);

        return response()->view('site.llms', ['articles' => Article::published()->latest('published_at')->limit(50)->get()])
            ->header('Content-Type', 'text/markdown; charset=UTF-8');
    }
}
