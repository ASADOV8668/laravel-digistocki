<?php

namespace App\Http\Controllers;

use App\Events\Support\TicketStatusChanged;
use App\Models\Support\CannedReply;
use App\Models\Support\Ticket;
use App\Models\User;
use App\Services\Support\CategoryTree;
use App\Services\Support\SupportFiles;
use App\Services\SystemOptions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SupportTicketController extends Controller
{
    public function index(Request $request, CategoryTree $tree)
    {
        $admin = $this->staffRoute($request);
        $canAssign = $admin && $request->user()->isAdmin();
        $operators = $canAssign ? $this->operators() : collect();
        $categories = $admin ? $tree->ordered() : collect();
        $filters = $request->validate([
            'q' => 'nullable|string|max:100',
            'status' => ['nullable', Rule::in(array_keys(Ticket::STATUSES))],
            'operator_id' => 'nullable|integer',
            'category_id' => 'nullable|integer',
        ]);

        $tickets = Ticket::query()->with(['category', 'operator'])
            ->when(! $admin, fn ($query) => $query->where('user_id', $request->user()->id))
            ->when($admin && ! $canAssign, fn ($query) => $query->where('operator_id', $request->user()->id))
            ->when($canAssign && ! empty($filters['operator_id']), fn ($query) => $query->where('operator_id', $filters['operator_id']))
            ->when($admin && ! empty($filters['category_id']), fn ($query) => $query->where('category_id', $filters['category_id']))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when(($filters['q'] ?? '') !== '', function ($query) use ($filters) {
                $search = '%'.$filters['q'].'%';
                $query->where(fn ($query) => $query->whereLike('reference', $search)
                    ->orWhereLike('title', $search)->orWhereLike('subject', $search));
            })->orderByDesc('updated_at')->orderByDesc('id')->paginate(25)->withQueryString();

        return view('support.tickets', compact('admin', 'canAssign', 'tickets', 'operators', 'categories', 'filters'));
    }

    public function create(Request $request, CategoryTree $tree, SystemOptions $options)
    {
        abort_unless($options->bool('support_tickets_enabled'), 403);

        return view('support.ticket-form', ['categories' => $tree->ordered(audience: $tree->audience($request->user()))]);
    }

    public function store(Request $request, CategoryTree $tree, SupportFiles $files, SystemOptions $options)
    {
        abort_unless($options->bool('support_tickets_enabled'), 403);
        $categories = $tree->ordered(audience: $tree->audience($request->user()));
        $data = $request->validate([
            'category_id' => ['required', 'integer', Rule::in($categories->keys()->all())],
            'subject_id' => ['nullable', 'integer', Rule::in($categories->keys()->all())],
            'subject' => 'required_without:subject_id|nullable|string|max:255',
            'title' => 'required|string|max:255',
            'body' => 'required|string|max:10000',
            'attachment' => SupportFiles::ATTACHMENT,
        ]);
        $subject = $categories->get((int) ($data['subject_id'] ?? 0));
        if ($subject && ! in_array((int) $data['category_id'], $subject->ancestors, true)) {
            throw ValidationException::withMessages(['subject_id' => 'موضوع را از زیرمجموعهٔ دستهٔ انتخاب‌شده انتخاب کنید.']);
        }
        $data['subject'] = $subject?->title ?? $data['subject'];
        $user = $request->user();
        $ticket = $files->save($data, ['attachment'], fn (array $data) => DB::transaction(function () use ($data, $user) {
            $ticket = Ticket::create([
                'category_id' => $data['category_id'],
                'subject' => $data['subject'],
                'title' => $data['title'],
                'user_id' => $user->id,
                'reference' => (string) Str::uuid(),
                'status' => 'new',
            ]);
            $this->message($ticket, $user, 'user', $data['body'], $data['attachment'] ?? null);

            return $ticket;
        }));

        return redirect()->route('support.tickets.show', $ticket)->with('status', 'درخواست شما ثبت شد.');
    }

    public function show(Request $request, Ticket $ticket)
    {
        $admin = $this->authorizeTicket($request, $ticket);
        $canAssign = $admin && $request->user()->isAdmin();
        $ticket->load(['category', 'operator']);
        $messages = $ticket->messages()->when(! $admin, fn ($query) => $query->whereIn('kind', ['user', 'operator']))
            ->orderByDesc('id')->paginate(25);
        $operators = $canAssign ? $this->operators() : collect();
        $replies = $admin ? CannedReply::query()->where('category_id', $ticket->category_id)->orderBy('title')->get() : collect();

        return view('support.ticket', compact('admin', 'canAssign', 'ticket', 'messages', 'operators', 'replies'));
    }

    public function reply(Request $request, SupportFiles $files, Ticket $ticket)
    {
        $admin = $this->authorizeTicket($request, $ticket);
        $data = $request->validate([
            'body' => 'required|string|max:50000',
            'attachment' => SupportFiles::ATTACHMENT,
            'internal' => $admin ? 'nullable|boolean' : 'prohibited',
        ]);
        $user = $request->user();

        $files->save($data, ['attachment'], fn (array $data) => DB::transaction(function () use ($ticket, $user, $admin, $data) {
            $ticket = Ticket::query()->lockForUpdate()->findOrFail($ticket->id);
            abort_unless($user->fresh()?->can($admin ? 'workOn' : 'viewOwn', $ticket), 404);
            $internal = (bool) ($data['internal'] ?? false);
            if ($ticket->status === 'closed' && ! $internal) {
                throw ValidationException::withMessages(['body' => 'برای پاسخ، تیکت باید باز باشد.']);
            }

            $this->message($ticket, $user, $internal ? 'note' : ($admin ? 'operator' : 'user'), $data['body'], $data['attachment'] ?? null);
            if (! $internal) {
                $this->changeStatus($ticket, $user, $admin ? 'answered' : 'pending');
                if ($admin && ! $ticket->first_answered_at) {
                    $ticket->first_answered_at = now();
                }
            }
            $ticket->touch();
        }, 3));

        return back()->with('status', 'پیام ثبت شد.');
    }

    public function update(Request $request, Ticket $ticket)
    {
        abort_unless($this->authorizeTicket($request, $ticket), 403);
        $canAssign = $request->user()->isAdmin();
        abort_if(! $canAssign && $request->exists('operator_id'), 403);
        $data = $request->validate([
            'status' => ['required', Rule::in(array_keys(Ticket::STATUSES))],
            'operator_id' => $canAssign ? 'present|nullable|integer' : 'prohibited',
        ]);

        DB::transaction(function () use ($ticket, $request, $data, $canAssign) {
            $ticket = Ticket::query()->lockForUpdate()->findOrFail($ticket->id);
            $actor = $request->user()->fresh();
            abort_unless($actor?->can('workOn', $ticket), 404);
            if ($canAssign && (int) $ticket->operator_id !== (int) $data['operator_id']) {
                abort_unless($actor->isAdmin(), 403);
                $operator = $data['operator_id'] === null ? null : $this->operatorQuery()->find($data['operator_id']);
                if ($data['operator_id'] !== null && ! $operator) {
                    throw ValidationException::withMessages(['operator_id' => 'یک اپراتور یا مدیر فعال برای واگذاری انتخاب کنید.']);
                }
                $ticket->operator_id = $data['operator_id'];
                $this->message($ticket, $request->user(), 'event', $operator ? 'اپراتور مسئول: '.$operator->name : 'واگذاری تیکت لغو شد.');
            }
            $this->changeStatus($ticket, $request->user(), $data['status']);
            $ticket->save();
        }, 3);

        return back()->with('status', 'تیکت به‌روزرسانی شد.');
    }

    public function attachment(Request $request, SupportFiles $files, Ticket $ticket, int $message)
    {
        $admin = $this->authorizeTicket($request, $ticket);
        $item = $ticket->messages()->when(! $admin, fn ($query) => $query->whereIn('kind', ['user', 'operator']))->findOrFail($message);

        return $files->response($item->attachment);
    }

    private function staffRoute(Request $request): bool
    {
        return $request->routeIs('admin.support.tickets.*');
    }

    private function authorizeTicket(Request $request, Ticket $ticket): bool
    {
        $admin = $this->staffRoute($request);
        abort_unless($request->user()->can($admin ? 'workOn' : 'viewOwn', $ticket), 404);

        return $admin;
    }

    private function operators()
    {
        return $this->operatorQuery()->orderBy('name')->pluck('name', 'id');
    }

    private function operatorQuery()
    {
        return User::query()->where('is_active', true)
            ->where(fn ($query) => $query->where('role', 'admin')->orWhere(fn ($query) => $query
                ->where('support_operator', true)
                ->whereDoesntHave('storefront', fn ($store) => $store->where('approval_status', 'approved'))));
    }

    private function changeStatus(Ticket $ticket, User $user, string $status): void
    {
        if ($ticket->status === $status) {
            return;
        }

        $previous = $ticket->status;
        $this->message($ticket, $user, 'event', 'وضعیت: '.Ticket::STATUSES[$previous].' ← '.Ticket::STATUSES[$status]);
        $ticket->status = $status;
        $ticket->resolved_at = $status === 'closed' ? now() : null;
        event(new TicketStatusChanged($ticket->id, $user->id, $previous, $status));
    }

    private function message(Ticket $ticket, User $user, string $kind, string $body, ?string $attachment = null): void
    {
        $ticket->messages()->create([
            'user_id' => $user->id,
            'sender' => $user->name,
            'kind' => $kind,
            'body' => $body,
            'attachment' => $attachment,
        ]);
    }
}
