<?php

namespace App\Services\AiDoctor;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Throwable;

class ProjectScanner
{
    public function scan(): array
    {
        abort_unless(config('ai-doctor.enabled'), 503, 'AI Doctor is disabled.');

        $startedAt = now();
        $checks = [];

        $this->checkJsonFile('composer.json', $checks);
        $this->checkJsonFile('package.json', $checks);
        $this->checkRequiredPaths($checks);
        $this->checkPhpSyntax($checks);
        $this->checkLaravelLog($checks);

        $failed = collect($checks)->where('status', 'failed')->count();
        $warnings = collect($checks)->where('status', 'warning')->count();

        $report = [
            'id' => (string) Str::uuid(),
            'started_at' => $startedAt->toIso8601String(),
            'completed_at' => now()->toIso8601String(),
            'status' => $failed > 0 ? 'issues_found' : ($warnings > 0 ? 'warnings' : 'healthy'),
            'summary' => [
                'total' => count($checks),
                'passed' => collect($checks)->where('status', 'passed')->count(),
                'warnings' => $warnings,
                'failed' => $failed,
            ],
            'checks' => $checks,
            'ai' => $this->analyseWithAi($checks),
            'fixes_applied' => [],
            'approval_required' => [],
            'mode' => 'hybrid-read-only-v1',
        ];

        $this->saveReport($report);

        return $report;
    }

    private function checkJsonFile(string $relativePath, array &$checks): void
    {
        $path = base_path($relativePath);

        if (!is_file($path) || !is_readable($path)) {
            $checks[] = [
                'name' => $relativePath,
                'status' => 'failed',
                'message' => 'Required project manifest is missing or unreadable.',
            ];
            return;
        }

        json_decode((string) file_get_contents($path), true);
        $valid = json_last_error() === JSON_ERROR_NONE;

        $checks[] = [
            'name' => $relativePath,
            'status' => $valid ? 'passed' : 'failed',
            'message' => $valid ? 'Valid JSON.' : 'Invalid JSON: '.json_last_error_msg(),
        ];
    }

    private function checkRequiredPaths(array &$checks): void
    {
        $required = [
            'artisan',
            'bootstrap/app.php',
            'routes/web.php',
            'routes/console.php',
            'app/Models/MatchGame.php',
            'app/Services',
            'database/migrations',
            'tests',
        ];

        foreach ($required as $relativePath) {
            $exists = file_exists(base_path($relativePath));
            $checks[] = [
                'name' => $relativePath,
                'status' => $exists ? 'passed' : 'failed',
                'message' => $exists ? 'Required path exists.' : 'Required project path is missing.',
            ];
        }
    }

    private function checkPhpSyntax(array &$checks): void
    {
        $roots = ['app', 'routes', 'config', 'database/migrations'];
        $files = [];

        foreach ($roots as $root) {
            $directory = base_path($root);
            if (!is_dir($directory)) {
                continue;
            }

            foreach (File::allFiles($directory) as $file) {
                if (strtolower($file->getExtension()) === 'php') {
                    $files[] = $file->getPathname();
                }
            }
        }

        sort($files);
        $limit = max(1, min(100, (int) config('ai-doctor.max_php_files', 60)));
        $truncated = count($files) > $limit;
        $files = array_slice($files, 0, $limit);

        if (!function_exists('proc_open')) {
            $checks[] = [
                'name' => 'PHP syntax',
                'status' => 'warning',
                'message' => 'PHP syntax lint was skipped because proc_open is unavailable on this host.',
            ];
            return;
        }

        $invalid = [];
        $unverified = 0;

        foreach ($files as $file) {
            try {
                $process = new Process([PHP_BINARY, '-l', $file]);
                $process->setTimeout(2);
                $process->run();

                if (!$process->isSuccessful()) {
                    $invalid[] = str_replace(base_path().DIRECTORY_SEPARATOR, '', $file);
                }
            } catch (Throwable) {
                $unverified++;
            }
        }

        $status = count($invalid) > 0 ? 'failed' : ($unverified > 0 || $truncated ? 'warning' : 'passed');
        $message = count($invalid).' syntax error(s) found across '.count($files).' checked PHP file(s).';

        if ($unverified > 0) {
            $message .= ' '.$unverified.' file(s) could not be verified.';
        }
        if ($truncated) {
            $message .= ' Scan limit reached; not all PHP files were checked.';
        }

        $checks[] = [
            'name' => 'PHP syntax',
            'status' => $status,
            'message' => $message,
            'files_checked' => count($files),
            'invalid_files' => $invalid,
        ];
    }

    private function checkLaravelLog(array &$checks): void
    {
        $path = storage_path('logs/laravel.log');

        if (!is_file($path) || !is_readable($path)) {
            $checks[] = [
                'name' => 'Laravel error log',
                'status' => 'warning',
                'message' => 'The default Laravel log file is not available or readable.',
            ];
            return;
        }

        $maxBytes = max(4096, (int) config('ai-doctor.max_log_bytes', 1048576));
        $size = filesize($path) ?: 0;
        $handle = fopen($path, 'rb');

        if ($handle === false) {
            $checks[] = [
                'name' => 'Laravel error log',
                'status' => 'warning',
                'message' => 'The Laravel log file could not be opened.',
            ];
            return;
        }

        if ($size > $maxBytes) {
            fseek($handle, -$maxBytes, SEEK_END);
        }

        $contents = stream_get_contents($handle) ?: '';
        fclose($handle);

        $errorCount = preg_match_all('/\b(?:ERROR|CRITICAL|ALERT|EMERGENCY)\b/i', $contents) ?: 0;

        $checks[] = [
            'name' => 'Laravel error log',
            'status' => $errorCount > 0 ? 'warning' : 'passed',
            'message' => $errorCount > 0
                ? $errorCount.' error-level log marker(s) found in the inspected log window. Log contents are not exposed in the dashboard or sent to AI.'
                : 'No error-level log markers found in the inspected log window.',
        ];
    }

    private function analyseWithAi(array $checks): array
    {
        if (!config('ai-doctor.ai_enabled')) {
            return [
                'status' => 'not_configured',
                'summary' => 'AI analysis is disabled. Configure an OpenAI-compatible endpoint to enable explanations.',
                'findings' => [],
            ];
        }

        $baseUrl = rtrim((string) config('ai-doctor.base_url'), '/');
        $model = (string) config('ai-doctor.model');

        if ($baseUrl === '' || $model === '') {
            return [
                'status' => 'configuration_error',
                'summary' => 'AI endpoint URL or model is missing.',
                'findings' => [],
            ];
        }

        // Only diagnostic names, statuses and generic messages are sent.
        // No source code, environment values, credentials, user data or raw logs are included.
        $safeChecks = array_map(fn (array $check) => [
            'name' => $check['name'],
            'status' => $check['status'],
            'message' => $check['message'],
        ], $checks);

        try {
            $request = Http::timeout(max(5, (int) config('ai-doctor.timeout', 20)))
                ->acceptJson();

            $apiKey = config('ai-doctor.api_key');
            if (is_string($apiKey) && $apiKey !== '') {
                $request = $request->withToken($apiKey);
            }

            $response = $request->post($baseUrl.'/chat/completions', [
                'model' => $model,
                'temperature' => 0.1,
                'response_format' => ['type' => 'json_object'],
                'messages' => [
                    [
                        'role' => 'system',
                        'content' => 'You are a read-only Laravel project diagnostics assistant. Analyze only the supplied check summaries. Never claim to have changed files. Return concise JSON with keys summary and findings; findings must be an array of objects with title, severity (low, medium, high), explanation, and recommended_action. Do not invent evidence.',
                    ],
                    [
                        'role' => 'user',
                        'content' => json_encode($safeChecks, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                    ],
                ],
            ]);

            if (!$response->successful()) {
                return [
                    'status' => 'unavailable',
                    'summary' => 'The AI endpoint returned HTTP '.$response->status().'.',
                    'findings' => [],
                ];
            }

            $content = (string) data_get($response->json(), 'choices.0.message.content', '');
            $decoded = json_decode($content, true);

            if (!is_array($decoded)) {
                return [
                    'status' => 'invalid_response',
                    'summary' => 'The AI endpoint response was not valid JSON.',
                    'findings' => [],
                ];
            }

            return [
                'status' => 'completed',
                'summary' => Str::limit((string) ($decoded['summary'] ?? 'AI analysis completed.'), 1200),
                'findings' => collect($decoded['findings'] ?? [])
                    ->filter(fn ($finding) => is_array($finding))
                    ->take(12)
                    ->map(fn (array $finding) => [
                        'title' => Str::limit((string) ($finding['title'] ?? 'Finding'), 180),
                        'severity' => in_array($finding['severity'] ?? '', ['low', 'medium', 'high'], true)
                            ? $finding['severity']
                            : 'medium',
                        'explanation' => Str::limit((string) ($finding['explanation'] ?? ''), 800),
                        'recommended_action' => Str::limit((string) ($finding['recommended_action'] ?? ''), 800),
                    ])->values()->all(),
            ];
        } catch (Throwable) {
            return [
                'status' => 'unavailable',
                'summary' => 'The AI endpoint could not be reached. The static scan completed normally.',
                'findings' => [],
            ];
        }
    }

    private function saveReport(array $report): void
    {
        $json = json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        Storage::disk('local')->put('ai-doctor/latest.json', $json);
        $historyName = now()->format('YmdHis').'-'.$report['id'].'.json';
        Storage::disk('local')->put('ai-doctor/reports/'.$historyName, $json);
    }

    public function latestReport(): ?array
    {
        if (!Storage::disk('local')->exists('ai-doctor/latest.json')) {
            return null;
        }

        $report = json_decode(Storage::disk('local')->get('ai-doctor/latest.json'), true);

        return is_array($report) ? $report : null;
    }

    public function recentReports(int $limit = 8): array
    {
        $files = collect(Storage::disk('local')->files('ai-doctor/reports'))
            ->sortDesc()
            ->take($limit);

        return $files->map(function (string $file) {
            $report = json_decode(Storage::disk('local')->get($file), true);

            return is_array($report) ? [
                'id' => $report['id'] ?? basename($file),
                'completed_at' => $report['completed_at'] ?? null,
                'status' => $report['status'] ?? 'unknown',
                'summary' => $report['summary'] ?? [],
            ] : null;
        })->filter()->values()->all();
    }
}
