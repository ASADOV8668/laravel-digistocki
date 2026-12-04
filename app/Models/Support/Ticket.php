<?php

namespace App\Models\Support;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Ticket extends Model
{
    public const STATUSES = [
        'new' => 'جدید',
        'pending' => 'در انتظار بررسی',
        'in_progress' => 'در حال پاسخگویی',
        'waiting_user' => 'منتظر پاسخ کاربر',
        'answered' => 'پاسخ داده شده',
        'closed' => 'بسته شده',
    ];

    protected $table = 'support_tickets';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['first_answered_at' => 'datetime', 'resolved_at' => 'datetime'];
    }

    public function getRouteKeyName(): string
    {
        return 'reference';
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function operator(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(TicketMessage::class);
    }

    public function ownedBy(User $user): bool
    {
        return (int) $this->user_id === $user->id;
    }
}
