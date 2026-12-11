
<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Services\TvsiirMatchImporter;
use App\Models\PendingMatch;
use Illuminate\Support\Facades\Artisan;
use App\Models\MatchGame;

$authenticateBot = function (Request $request): bool {
    $token = config('services.footlive.bot_token');

    return !empty($token)
        && hash_equals($token, (string) $request->bearerToken());
};

// Test connection
Route::post('/bot/heartbeat', function (Request $request) use ($authenticateBot) {
    if (!$authenticateBot($request)) {
        return response()->json(['message' => 'Unauthorized'], 401);
    }

    return response()->json([
        'status' => 'ok',
        'message' => 'FootLive bot connected',
        'time' => now()->toIso8601String(),
    ]);
});

// Import matches
Route::post('/bot/import-matches', function (
    Request $request,
    TvsiirMatchImporter $importer
) use ($authenticateBot) {

    if (!$authenticateBot($request)) {
        return response()->json(['message' => 'Unauthorized'], 401);
    }

    try {
        $result = $importer->import();

        return response()->json([
            'status' => 'success',
            'result' => $result,
        ]);

    } catch (\Throwable $e) {
        report($e);

        return response()->json([
            'status' => 'error',
            'message' => 'Import failed',
        ], 500);
    }
});

// Get approved matches that need stream checking
Route::get('/bot/stream-candidates', function (
    Request $request
) use ($authenticateBot) {

    if (!$authenticateBot($request)) {
        return response()->json(['message' => 'Unauthorized'], 401);
    }

    $matches = PendingMatch::query()
        ->where('review_status', 'approved')
        ->whereNotNull('match_game_id')
        ->whereNotNull('source_url')
        ->whereNotNull('home_team_source_name')
        ->whereNotNull('away_team_source_name')
        ->whereBetween('starts_at', [
            now()->subHours(3),
            now()->addMinutes(30),
        ])
        ->whereHas('matchGame', function ($query) {
            $query->whereNull('stream_url')
                ->where(function ($statusQuery) {
                    $statusQuery->whereNull('status')
                        ->orWhere('status', '!=', 'finished');
                });
        })
        ->orderBy('starts_at')
        ->get([
            'id',
            'match_game_id',
            'home_team_name',
            'away_team_name',
            'home_team_source_name',
            'away_team_source_name',
            'source_url',
            'starts_at',
        ]);

    return response()->json([
        'status' => 'success',
        'count' => $matches->count(),
        'matches' => $matches,
    ]);
});

// Save discovered stream URL
Route::post('/bot/save-stream', function (
    Request $request
) use ($authenticateBot) {

    if (!$authenticateBot($request)) {
        return response()->json(['message' => 'Unauthorized'], 401);
    }

    $data = $request->validate([
        'pending_match_id' => ['required', 'integer'],
        'stream_url' => ['required', 'url', 'max:2000'],
    ]);

    $pending = PendingMatch::findOrFail($data['pending_match_id']);

    if (
        $pending->review_status !== 'approved' ||
        !$pending->match_game_id
    ) {
        return response()->json([
            'status' => 'error',
            'message' => 'Match is not approved.',
        ], 422);
    }

    $url = $data['stream_url'];
    $parsed = parse_url($url);
    $host = strtolower($parsed['host'] ?? '');
    $path = $parsed['path'] ?? '';

    if (
        !preg_match('/(^|\.)((sirtv\.info)|(siiir\.online))$/i', $host) ||
        $path !== '/playerv5.php'
    ) {
        return response()->json([
            'status' => 'error',
            'message' => 'Stream URL is not from the approved provider.',
        ], 422);
    }

    parse_str($parsed['query'] ?? '', $params);

    if (empty($params['match']) || empty($params['key'])) {
        return response()->json([
            'status' => 'error',
            'message' => 'Stream URL is incomplete.',
        ], 422);
    }

    $match = MatchGame::findOrFail($pending->match_game_id);

    if ($match->stream_url) {
        return response()->json([
            'status' => 'already_saved',
            'message' => 'A stream URL already exists.',
        ]);
    }

    // Save player URL and immediately mark match as live
    $match->stream_url = $url;
    $match->status = 'live';
    $match->save();

    return response()->json([
        'status' => 'success',
        'message' => 'Stream URL saved and match marked as live.',
        'match_game_id' => $match->id,
    ]);
});

// Automatically change scheduled matches to live at kickoff
Route::post('/bot/update-match-statuses', function (
    Request $request
) use ($authenticateBot) {

    if (!$authenticateBot($request)) {
        return response()->json(['message' => 'Unauthorized'], 401);
    }

    $now = now();

    $updated = MatchGame::query()
        ->where('status', 'scheduled')
        ->whereNotNull('starts_at')
        ->where('starts_at', '>=', $now->copy()->subHours(3))
        ->where('starts_at', '<=', $now)
        ->update([
            'status' => 'live',
        ]);

    return response()->json([
        'status' => 'success',
        'updated' => $updated,
        'checked_at' => $now->toIso8601String(),
    ]);
});

// Run Laravel Scheduler from GitHub Actions
Route::post('/bot/run-scheduler', function (
    Request $request
) use ($authenticateBot) {

    if (!$authenticateBot($request)) {
        return response()->json([
            'status' => 'error',
            'message' => 'Unauthorized',
        ], 401);
    }

    try {
        $exitCode = Artisan::call('schedule:run');
        $output = Artisan::output();

        if ($exitCode !== 0) {
            return response()->json([
                'status' => 'error',
                'message' => 'Scheduler failed',
            ], 500);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Scheduler executed',
            'output' => $output,
            'time' => now()->toIso8601String(),
        ]);

    } catch (\Throwable $e) {
        report($e);

        return response()->json([
            'status' => 'error',
            'message' => 'Scheduler execution failed',
        ], 500);
    }
});
