<?php

return [
    // Keep the existing deterministic parser as the default until smart mode
    // has been evaluated against a labelled seller corpus.
    'smart_mode' => (bool) env('LISTING_IMPORT_SMART_MODE', false),
    'max_detected_rows' => (int) env('LISTING_IMPORT_MAX_ROWS', 250),
    'async_threshold_bytes' => (int) env('LISTING_IMPORT_ASYNC_THRESHOLD_BYTES', 12000),
    'model_match' => [
        'auto_select_score' => (int) env('LISTING_IMPORT_MODEL_AUTO_SCORE', 92),
        'minimum_margin' => (int) env('LISTING_IMPORT_MODEL_MIN_MARGIN', 12),
        'suggestion_score' => (int) env('LISTING_IMPORT_MODEL_SUGGESTION_SCORE', 70),
        'candidate_limit' => 3,
    ],
    // Review bands for explainable rule scores. These are not statistical probabilities.
    'confidence_thresholds' => [
        'strong' => 95,
        'review' => 80,
        'ambiguous' => 60,
    ],
];
