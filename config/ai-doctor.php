<?php

return [
    /*
    |--------------------------------------------------------------------------
    | FootLive AI Doctor
    |--------------------------------------------------------------------------
    |
    | The scanner is read-only. AI analysis is optional and uses an
    | OpenAI-compatible chat-completions endpoint when configured.
    |
    */
    'enabled' => (bool) env('AI_DOCTOR_ENABLED', true),
    'ai_enabled' => (bool) env('AI_DOCTOR_AI_ENABLED', false),
    'base_url' => env('AI_DOCTOR_BASE_URL', 'http://127.0.0.1:11434/v1'),
    'api_key' => env('AI_DOCTOR_API_KEY'),
    'model' => env('AI_DOCTOR_MODEL', 'qwen2.5-coder:7b'),
    'timeout' => (int) env('AI_DOCTOR_TIMEOUT', 20),
    'max_php_files' => (int) env('AI_DOCTOR_MAX_PHP_FILES', 120),
    'max_log_bytes' => (int) env('AI_DOCTOR_MAX_LOG_BYTES', 1048576),

    // Deliberately disabled in v1. No source file is ever edited by the scanner.
    'auto_fix_enabled' => false,
];
