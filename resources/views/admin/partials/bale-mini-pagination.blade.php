@if ($items->hasPages())
    <nav class="flex flex-wrap justify-between gap-3 font-bold text-primary" aria-label="صفحه‌بندی">
        @if ($items->previousPageUrl())
            <a class="font-bold text-primary" href="{{ $items->previousPageUrl() }}">صفحه قبل</a>
        @endif
        <span>صفحه {{ $items->currentPage() }} از {{ $items->lastPage() }}</span>
        @if ($items->nextPageUrl())
            <a class="font-bold text-primary" href="{{ $items->nextPageUrl() }}">صفحه بعد</a>
        @endif
    </nav>
@endif
