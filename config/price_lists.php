<?php

return [
    'enabled' => (bool) env('PRICE_LISTS_ENABLED', true),
    'public_max_age_hours' => (int) env('PRICE_LISTS_PUBLIC_MAX_AGE_HOURS', 24),
    'quota_limit' => (int) env('PRICE_LISTS_QUOTA_LIMIT', 3),
    'quota_window_hours' => (int) env('PRICE_LISTS_QUOTA_WINDOW_HOURS', 24),
    'max_rows' => (int) env('PRICE_LISTS_MAX_ROWS', 100),
    'max_text_length' => (int) env('PRICE_LISTS_MAX_TEXT_LENGTH', 40000),
    'page_size' => (int) env('PRICE_LISTS_PAGE_SIZE', 12),
];
