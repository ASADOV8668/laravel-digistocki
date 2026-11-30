@php
    $isRejected = $listing->status->value === 'rejected';
    $decision = $isRejected || ($showModerator ?? false) ? $listing->latestRejection : null;
    $note = $isRejected ? $listing->rejection_reason : $decision?->note;
@endphp
@if ($decision || $note)
    <div class="mt-2 space-y-1 rounded-lg bg-error/5 p-2 text-xs leading-6">
        <p class="font-bold text-error">{{ $isRejected ? 'علت رد آگهی' : 'آخرین سابقهٔ رد آگهی' }}</p>
        @if ($decision && $decision->reasons->isNotEmpty())
            <ul class="list-disc ps-4">
                @foreach ($decision->reasons as $reason)
                    <li>{{ $reason->pivot->title }}</li>
                @endforeach
            </ul>
        @endif
        @if ($note)
            <p class="whitespace-pre-wrap break-words">{{ $note }}</p>
        @endif
        @if (($showModerator ?? false) && $decision)
            <p>{{ $decision->admin_name }} · {{ \App\Support\PersianDate::format($decision->created_at, 'Y/m/d H:i') }}</p>
        @endif
    </div>
@endif
