<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Support\Article;
use App\Models\Support\CannedReply;
use App\Models\Support\Category;
use App\Models\Support\Faq;
use App\Models\Support\Ticket;
use App\Models\User;
use App\Services\Support\CategoryTree;
use App\Services\Support\SupportFiles;
use App\Services\SystemOptions;
use Illuminate\Database\ForeignKeyConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SupportController extends Controller
{
    public const SECTIONS = [
        'categories' => 'مدیریت دسته‌بندی‌ها',
        'articles' => 'مدیریت مقالات و راهنماها',
        'faqs' => 'مدیریت سؤالات متداول',
        'tickets' => 'مدیریت تیکت‌های پشتیبانی',
        'replies' => 'مدیریت پاسخ‌های آماده',
        'reports' => 'آمار و گزارش‌ها',
        'settings' => 'تنظیمات راهنما و پشتیبانی',
    ];

    public const ARTICLE_STATUSES = ['draft' => 'پیش‌نویس', 'published' => 'منتشرشده', 'inactive' => 'غیرفعال'];

    private const MODELS = ['categories' => Category::class, 'articles' => Article::class, 'faqs' => Faq::class, 'replies' => CannedReply::class];

    private const FILES = ['cover', 'inline_image', 'attachment'];

    public function index(Request $request, CategoryTree $tree, string $section)
    {
        $query = self::MODELS[$section]::query();
        $search = $request->validate(['q' => 'nullable|string|max:100'])['q'] ?? '';
        if ($search !== '') {
            $query->where(function ($query) use ($search, $section) {
                $query->whereLike('title', '%'.$search.'%');
                if ($section !== 'categories') {
                    $query->orWhereLike('body', '%'.$search.'%');
                }
            });
        }

        $categories = $tree->ordered();
        $items = $section === 'categories'
            ? $categories->only($query->pluck('id')->all())
            : $query->latest('id')->paginate(25)->withQueryString();

        return view('admin.support.content-index', compact('section', 'items', 'categories', 'search'));
    }

    public function form(CategoryTree $tree, string $section, ?int $id = null)
    {
        $item = $id === null ? new (self::MODELS[$section]) : self::MODELS[$section]::findOrFail($id);

        return view('admin.support.content-form', ['section' => $section, 'item' => $item, 'categories' => $tree->ordered()]);
    }

    public function save(Request $request, CategoryTree $tree, SupportFiles $files, string $section, ?int $id = null)
    {
        $item = $id === null ? new (self::MODELS[$section]) : self::MODELS[$section]::findOrFail($id);
        $rules = ['title' => 'required|string|max:255'];

        if ($section !== 'replies') {
            $rules += ['audience' => ['required', Rule::in(array_keys(CategoryTree::AUDIENCES))], 'position' => 'required|integer|min:0|max:1000000'];
        }

        if ($section === 'categories') {
            $rules += [
                'description' => 'nullable|string|max:4000',
                'icon' => ['nullable', Rule::in(array_keys(CategoryTree::ICONS))],
                'parent_id' => 'nullable|integer|exists:support_categories,id',
                'active' => 'required|boolean',
            ];
        } else {
            $rules += ['category_id' => 'required|integer|exists:support_categories,id', 'body' => 'required|string|max:50000'];
        }

        if ($section === 'faqs') {
            $rules['active'] = 'required|boolean';
        }

        if ($section === 'articles') {
            $rules += [
                'description' => 'nullable|string|max:4000',
                'status' => ['required', Rule::in(array_keys(self::ARTICLE_STATUSES))],
                'subcategory_id' => 'nullable|integer|exists:support_categories,id',
                'video_url' => 'nullable|url:http,https|max:2048',
                'cover' => SupportFiles::IMAGE,
                'inline_image' => SupportFiles::IMAGE,
                'attachment' => SupportFiles::ATTACHMENT,
            ];
        }

        $data = $request->validate($rules);
        if ($section === 'categories') {
            $data['parent_id'] ??= null;
            DB::transaction(function () use ($tree, $item, $data) {
                $categories = Category::query()->orderBy('id')->lockForUpdate()->get()->keyBy('id');
                $category = $item->exists ? $categories->get($item->id) : $item;
                abort_unless($category, 404);
                $category->fill($data)->save();
                $categories->put($category->id, $category);
                if ($tree->ordered($categories)->count() !== $categories->count()) {
                    throw ValidationException::withMessages(['parent_id' => 'انتخاب والد باعث ایجاد چرخه یا عبور از سقف ۲۰ سطح می‌شود.']);
                }
            }, 3);
        } elseif ($section === 'articles') {
            if (! empty($data['subcategory_id'])) {
                $subcategory = $tree->ordered()->get((int) $data['subcategory_id']);
                if (($subcategory?->ancestors[0] ?? null) !== (int) $data['category_id']) {
                    throw ValidationException::withMessages(['subcategory_id' => 'زیردسته باید از دستهٔ اصلی انتخاب شود.']);
                }
                $data['category_id'] = $subcategory->id;
            }
            unset($data['subcategory_id']);
            $previous = $files->save($data, self::FILES, fn (array $attributes) => DB::transaction(function () use ($attributes, $item, $request) {
                $article = $item->exists ? Article::query()->lockForUpdate()->findOrFail($item->id) : new Article;
                $previous = $article->only(array_intersect(self::FILES, array_keys($attributes)));
                $oldStatus = $article->status;
                $article->fill($attributes)->save();
                if ($oldStatus !== $article->status) {
                    $this->audit($request->user(), 'article_status', $article->id, ['from' => $oldStatus, 'to' => $article->status]);
                }

                return $previous;
            }, 3));
            $files->delete($previous);
        } else {
            $item->fill($data)->save();
        }

        return redirect()->route('admin.support.content.index', $section)->with('status', 'اطلاعات ذخیره شد.');
    }

    public function destroy(Request $request, SupportFiles $files, string $section, int $id)
    {
        try {
            $item = DB::transaction(function () use ($request, $section, $id) {
                $item = self::MODELS[$section]::query()->lockForUpdate()->findOrFail($id);
                if ($section === 'categories' && (
                    Category::where('parent_id', $id)->exists()
                    || Article::where('category_id', $id)->exists()
                    || Faq::where('category_id', $id)->exists()
                    || CannedReply::where('category_id', $id)->exists()
                    || Ticket::where('category_id', $id)->exists()
                )) {
                    throw ValidationException::withMessages(['category' => 'دسته‌بندی دارای زیرمجموعه یا محتوای وابسته است.']);
                }
                $item->delete();
                $this->audit($request->user(), 'content_deleted', $id, ['section' => $section]);

                return $item;
            }, 3);
        } catch (ForeignKeyConstraintViolationException) {
            throw ValidationException::withMessages(['category' => 'دسته‌بندی دارای زیرمجموعه یا محتوای وابسته است.']);
        }

        if ($section === 'articles') {
            $files->delete($item->only(self::FILES));
        }

        return back()->with('status', 'مورد انتخاب‌شده حذف شد.');
    }

    public function preview(Article $article)
    {
        return view('admin.support.preview', ['article' => $article]);
    }

    public function articleFile(SupportFiles $files, Article $article, string $field)
    {
        return $files->response($article->{$field}, $field === 'attachment');
    }

    public function settings(Request $request, SystemOptions $options)
    {
        $query = $request->validate(['operator_q' => 'nullable|string|max:100'])['operator_q'] ?? '';
        $accounts = User::query()->with('storefront')->where('role', 'user')
            ->when($query === '', fn ($users) => $users->where('support_operator', true))
            ->when($query !== '', fn ($users) => $users->where(fn ($users) => $users
                ->whereLike('name', '%'.$query.'%')->orWhereLike('mobile', '%'.$query.'%')))
            ->orderBy('name')->orderBy('id')->paginate(15)->withQueryString();

        return view('admin.support.settings', ['ticketsEnabled' => $options->bool('support_tickets_enabled'), 'accounts' => $accounts, 'query' => $query]);
    }

    public function updateOperator(Request $request, User $operator)
    {
        $enabled = (bool) $request->validate(['enabled' => 'required|boolean'])['enabled'];
        DB::transaction(function () use ($request, $operator, $enabled) {
            $operator = User::query()->lockForUpdate()->findOrFail($operator->id);
            abort_unless($operator->isUser() && (! $enabled || ($operator->is_active && ! $operator->isSeller())), 422);
            if ($operator->support_operator !== $enabled) {
                $operator->forceFill(['support_operator' => $enabled])->save();
                $this->audit($request->user(), 'operator_access', $operator->id, ['enabled' => $enabled]);
            }
        }, 3);

        return back()->with('status', 'دسترسی اپراتور به‌روزرسانی شد.');
    }

    private function audit(User $actor, string $action, int $target, array $details): void
    {
        DB::table('support_audit_logs')->insert([
            'actor_id' => $actor->id, 'action' => $action, 'target_id' => $target,
            'details' => json_encode($details, JSON_THROW_ON_ERROR), 'created_at' => now(),
        ]);
    }

    public function updateSettings(Request $request, SystemOptions $options)
    {
        $data = $request->validate([
            'support_tickets_enabled' => 'required|boolean',
        ]);
        $options->set('support_tickets_enabled', $data['support_tickets_enabled'], 'boolean');

        return back()->with('status', 'تنظیمات ذخیره شد.');
    }

    public function reports()
    {
        $articles = Article::query()->select('support_articles.*')
            ->addSelect([
                'helpful' => DB::table('support_article_votes')->selectRaw('count(*)')->whereColumn('article_id', 'support_articles.id')->where('helpful', true),
                'unhelpful' => DB::table('support_article_votes')->selectRaw('count(*)')->whereColumn('article_id', 'support_articles.id')->where('helpful', false),
            ]);
        $published = Article::query()->where('status', 'published');
        $most = (clone $published)->orderByDesc('views')->orderBy('id')->limit(5)->get();
        $least = $published->orderBy('views')->orderBy('id')->limit(5)->get();
        $articles = $articles->orderByDesc('views')->orderBy('id')->paginate(25);
        $totals = ['total' => 0, 'closed' => 0, 'first_count' => 0, 'first_seconds' => 0, 'resolved_count' => 0, 'resolved_seconds' => 0];
        foreach (Ticket::query()->select(['id', 'status', 'created_at', 'first_answered_at', 'resolved_at'])->lazyById() as $ticket) {
            $totals['total']++;
            $totals['closed'] += (int) ($ticket->status === 'closed');
            foreach (['first' => 'first_answered_at', 'resolved' => 'resolved_at'] as $metric => $field) {
                if ($ticket->{$field}) {
                    $totals[$metric.'_count']++;
                    $totals[$metric.'_seconds'] += $ticket->created_at->diffInSeconds($ticket->{$field});
                }
            }
        }

        $operators = User::query()->where(fn ($query) => $query->where('role', 'admin')->orWhere('support_operator', true)
            ->orWhereExists(fn ($messages) => $messages->selectRaw('1')->from('support_ticket_messages')
                ->whereColumn('user_id', 'users.id')->where('kind', 'operator')))->orderBy('name')->addSelect([
            'assigned' => Ticket::query()->selectRaw('count(*)')->whereColumn('operator_id', 'users.id'),
            'closed' => Ticket::query()->selectRaw('count(*)')->whereColumn('operator_id', 'users.id')->where('status', 'closed'),
            'replied' => DB::table('support_ticket_messages')->selectRaw('count(distinct ticket_id)')->whereColumn('user_id', 'users.id')->where('kind', 'operator'),
        ])->paginate(20, ['*'], 'operators')->withQueryString();
        $articles->withQueryString();

        return view('admin.support.reports', compact('articles', 'most', 'least', 'totals', 'operators'));
    }
}
