<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Master switch
    |--------------------------------------------------------------------------
    |
    | Off by default. Cleaning rewrites stored content, so it must be an
    | explicit opt-in per environment.
    |
    */

    'enabled' => env('CONTENT_CLEANER_ENABLED', false),

    /*
    |--------------------------------------------------------------------------
    | Sidecar service
    |--------------------------------------------------------------------------
    |
    | The watermarks-remover HTTP service. Bind it to loopback only and always
    | set an API key -- the service itself only warns on a public bind.
    |
    */

    'url' => env('WATERMARKS_SERVICE_URL', 'http://127.0.0.1:8765'),

    'api_key' => env('WATERMARKS_SERVER_API_KEY'),

    /*
    | Seconds. Cleaning a 60 KB document measured at ~70 ms, but the sidecar has
    | no backpressure, so size this against real load rather than a single call.
    */

    'timeout' => (int) env('CONTENT_CLEANER_TIMEOUT', 3),

    'connect_timeout' => (int) env('CONTENT_CLEANER_CONNECT_TIMEOUT', 1),

    /*
    |--------------------------------------------------------------------------
    | Failure behaviour
    |--------------------------------------------------------------------------
    |
    | fail_open: a dead or slow sidecar returns the input unchanged instead of
    | throwing. Generation jobs must never die because a post-processor is down.
    | Turn this off only where uncleaned content is worse than no content.
    |
    */

    'fail_open' => env('CONTENT_CLEANER_FAIL_OPEN', true),

    /*
    |--------------------------------------------------------------------------
    | Text cleaning
    |--------------------------------------------------------------------------
    |
    | nfkc and aggressive_homoglyphs are deliberately off. NFKC folds typography
    | and ligatures in product copy; homoglyph folding targets adversarial input,
    | not our own model's output.
    |
    | preserve_nbsp: the sidecar always rewrites U+00A0 to a plain space and
    | offers no switch for it. When this is true, HTML payloads get their
    | non-breaking spaces swapped to the ASCII entity `&#160;` before the call
    | and restored afterwards, so "10 kg" survives. Plain-text payloads are
    | unaffected by this setting.
    |
    */

    'options' => [
        'nfkc' => false,
        'aggressive_homoglyphs' => false,
    ],

    'preserve_nbsp' => env('CONTENT_CLEANER_PRESERVE_NBSP', true),

    /*
    |--------------------------------------------------------------------------
    | Verification
    |--------------------------------------------------------------------------
    |
    | Stylometry is English-only and HTML-naive: score plain visible text, and
    | only for the locales listed here. `threshold` mirrors the tool's own
    | DEFAULT_THRESHOLD. Scores are stored on a 0-100 scale to match the
    | existing ai_detections contract, so the raw 0-1 value is multiplied by 100.
    |
    */

    'stylometry' => [
        'enabled' => env('CONTENT_CLEANER_STYLOMETRY', true),
        'locales' => ['en'],
        'threshold' => (float) env('CONTENT_CLEANER_STYLOMETRY_THRESHOLD', 0.65),
        'score_scale' => 100,
        'min_words' => 30,
    ],

    /*
    |--------------------------------------------------------------------------
    | Images
    |--------------------------------------------------------------------------
    |
    | Metadata and provenance only: C2PA/JUMBF, XMP, EXIF, generator tags.
    | Pixel-domain watermarks (SynthID and friends) are NOT removed -- that
    | needs the CtrlRegen backend, which is not part of this deployment.
    |
    */

    'media' => [
        'enabled' => env('CONTENT_CLEANER_MEDIA', true),
        'max_bytes' => (int) env('CONTENT_CLEANER_MEDIA_MAX_BYTES', 33_554_432),
    ],

    /*
    |--------------------------------------------------------------------------
    | Logging
    |--------------------------------------------------------------------------
    |
    | Counts only. Never log payload content or the bearer token.
    |
    */

    'log_channel' => env('CONTENT_CLEANER_LOG_CHANNEL'),

];
