<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\Support\Article;
use App\Models\Support\Faq;
use App\Services\Support\CategoryTree;
use App\Services\Support\SupportFiles;
use App\Services\SystemOptions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SupportController extends Controller
{
    public function index(Request $request, SystemOptions $options, CategoryTree $tree)
    {
        $filters = $request->validate(['q' => 'nullable|string|max:100', 'category' => 'nullable|integer']);
        $search = $filters['q'] ?? '';
        $selected = (int) ($filters['category'] ?? 0);
        $audience = $tree->audience($request->user());
        $categories = $tree->ordered(audience: $audience);
        abort_if($selected && ! $categories->has($selected), 404);
        $filterIds = $selected
            ? $categories->filter(fn ($item) => $item->id === $selected || in_array($selected, $item->ancestors, true))->keys()
            : $categories->keys();

        $articles = Article::query()->where('status', 'published');
        $faqs = Faq::query()->where('active', true);
        foreach ([$articles, $faqs] as $query) {
            $query->whereIntegerInRaw('category_id', $filterIds)->whereIn('audience', ['both', $audience])
                ->when($search !== '', fn ($query) => $query->where(fn ($query) => $query
                    ->whereLike('title', '%'.$search.'%')
                    ->orWhereLike('body', '%'.$search.'%')))
                ->orderBy('position')->orderBy('id');
        }

        return view('support.index', [
            'settings' => $options->all(),
            'categories' => $categories,
            'selected' => $selected,
            'search' => $search,
            'articles' => $articles->paginate(12, ['*'], 'articles')->withQueryString(),
            'faqs' => $faqs->paginate(12, ['*'], 'faqs')->withQueryString(),
        ]);
    }

    public function article(Request $request, CategoryTree $tree, Article $article)
    {
        $categories = $this->authorizeArticle($request, $tree, $article);
        $category = $categories->get($article->category_id);
        $branch = $category->parent_id ?? $category->id;
        $relatedCategoryIds = $categories->filter(fn ($item) => $item->id === $branch || in_array($branch, $item->ancestors, true))->keys();
        $related = Article::query()->where('status', 'published')->whereKeyNot($article->id)
            ->whereIn('audience', ['both', $tree->audience($request->user())])
            ->whereIntegerInRaw('category_id', $relatedCategoryIds)
            ->orderByRaw('CASE WHEN category_id = ? THEN 0 ELSE 1 END', [$article->category_id])
            ->orderBy('position')->orderBy('id')->limit(4)->get();
        $vote = $request->user() ? DB::table('support_article_votes')->where('article_id', $article->id)
            ->where('user_id', $request->user()->id)->value('helpful') : null;
        if ($request->isMethod('GET')) {
            $article->increment('views');
        }

        return view('support.article', compact('article', 'category', 'related', 'vote'));
    }

    public function vote(Request $request, CategoryTree $tree, Article $article)
    {
        $this->authorizeArticle($request, $tree, $article);
        $data = $request->validate(['helpful' => 'required|boolean']);
        DB::table('support_article_votes')->upsert([
            'article_id' => $article->id, 'user_id' => $request->user()->id, 'helpful' => $data['helpful'],
        ], ['article_id', 'user_id'], ['helpful']);

        return back()->with('status', 'رأی شما ثبت شد.');
    }

    public function articleFile(Request $request, CategoryTree $tree, SupportFiles $files, Article $article, string $field)
    {
        $this->authorizeArticle($request, $tree, $article);

        return $files->response($article->{$field}, $field === 'attachment');
    }

    private function authorizeArticle(Request $request, CategoryTree $tree, Article $article): \Illuminate\Support\Collection
    {
        $audience = $tree->audience($request->user());
        $categories = $tree->ordered(audience: $audience);
        abort_unless($article->status === 'published'
            && in_array($article->audience, ['both', $audience], true)
            && $categories->has($article->category_id), 404);

        return $categories;
    }
}
