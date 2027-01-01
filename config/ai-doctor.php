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
    'max_php_files' => (int) env('AI_DOCTOR_MAX_PHP_FILES', 60),
    'max_log_bytes' => (int) env('AI_DOCTOR_MAX_LOG_BYTES', 1048576),

    // Repairs are submitted as GitHub pull requests; the live server is never edited.
    'repository' => env('AI_DOCTOR_GITHUB_REPOSITORY', 'bil2l-0/footlive'),
    'github_token' => env('AI_DOCTOR_GITHUB_TOKEN'),
    'base_branch' => env('AI_DOCTOR_GITHUB_BASE_BRANCH', 'main'),
    'auto_pr_low_risk' => (bool) env('AI_DOCTOR_AUTO_PR_LOW_RISK', true),
    'max_source_bytes' => (int) env('AI_DOCTOR_MAX_SOURCE_BYTES', 20000),
    'max_proposals_per_scan' => (int) env('AI_DOCTOR_MAX_PROPOSALS_PER_SCAN', 3),
    'auto_fix_enabled' => false,

];
