<a href="{{ $sortUrl($column) }}" class="inline-flex items-center gap-1 rounded px-1 py-1 hover:text-primary focus-visible:outline focus-visible:outline-2 {{ $sortDirections[$column] !== 'none' ? 'text-primary' : '' }}"
    aria-label="مرتب‌سازی {{ $label }}، {{ $sortDirections[$column] === 'ascending' ? 'نزولی' : ($sortDirections[$column] === 'descending' ? 'صعودی' : 'بر اساس این ستون') }}">
    {{ $label }}
    <span aria-hidden="true">{{ $sortDirections[$column] === 'ascending' ? '↑' : ($sortDirections[$column] === 'descending' ? '↓' : '↕') }}</span>
</a>
