@props(['links'])

@if ($links->isNotEmpty())
    <nav class="seller-social-links" aria-label="شبکه‌های اجتماعی فروشنده">
        @foreach ($links as $social)
            <a href="{{ $social['url'] }}" target="_blank" rel="noopener noreferrer"
                aria-label="{{ $social['label'] }} فروشنده" title="{{ $social['label'] }} فروشنده"
                data-platform="{{ $social['platform'] }}" class="seller-social-glass">
                <x-social-icon :platform="$social['platform']" class="seller-social-glass__icon" />
            </a>
        @endforeach
    </nav>
@endif
